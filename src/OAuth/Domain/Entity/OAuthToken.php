<?php

declare(strict_types=1);

namespace App\OAuth\Domain\Entity;

use App\OAuth\Domain\Exception\OAuthException;
use App\OAuth\Domain\ValueObject\OAuthSecret;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * One connection of an application to the user's account: the current access/refresh pair.
 * A refresh writes the new pair into the same row, so the old refresh token stops working.
 * Every refresh token of the connection carries the same family (see OAuthSecret); a token of
 * the family that is not the current one is a replay — the pair leaked, and the connection is
 * revoked (RFC 9700 §4.14.2). Connections issued before families existed have none until their
 * next refresh.
 */
#[ORM\Entity]
#[ORM\Table(name: 'oauth_tokens')]
#[ORM\Index(name: 'idx_oauth_tokens_user', columns: ['user_id'])]
#[ORM\UniqueConstraint(name: 'uniq_oauth_tokens_access', columns: ['access_token_hash'])]
#[ORM\UniqueConstraint(name: 'uniq_oauth_tokens_refresh', columns: ['refresh_token_hash'])]
#[ORM\UniqueConstraint(name: 'uniq_oauth_tokens_refresh_family', columns: ['refresh_family_hash'])]
final class OAuthToken
{
    public const string ACCESS_LIFETIME = '+1 hour';
    public const int ACCESS_LIFETIME_SECONDS = 3600;
    public const string REFRESH_LIFETIME = '+90 days';

    // last_used_at is for "Connected applications"; minute precision spares a write per request
    private const int TOUCH_INTERVAL_SECONDS = 60;

    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private UuidInterface $id;

    #[ORM\Column(length: 64)]
    private string $accessTokenHash;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private \DateTimeImmutable $accessExpiresAt;

    #[ORM\Column(length: 64)]
    private string $refreshTokenHash;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private \DateTimeImmutable $refreshExpiresAt;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $refreshFamilyHash = null;

    #[ORM\Column(type: 'uuid')]
    private UuidInterface $clientId;

    #[ORM\Column(type: 'uuid')]
    private UuidInterface $userId;

    #[ORM\Column(type: 'text')]
    private string $resource;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetimetz_micro', nullable: true, columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private ?\DateTimeImmutable $lastUsedAt = null;

    #[ORM\Column(type: 'datetimetz_micro', nullable: true, columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private ?\DateTimeImmutable $revokedAt = null;

    private function __construct(
        UuidInterface $id,
        UuidInterface $clientId,
        UuidInterface $userId,
        string $resource,
        string $accessToken,
        string $refreshToken,
        \DateTimeImmutable $now,
    ) {
        $this->id = $id;
        $this->clientId = $clientId;
        $this->userId = $userId;
        $this->resource = $resource;
        $this->createdAt = $now;
        $this->setPair($accessToken, $refreshToken, $now);
    }

    public static function issue(
        UuidInterface $id,
        UuidInterface $clientId,
        UuidInterface $userId,
        string $resource,
        string $accessToken,
        string $refreshToken,
        \DateTimeImmutable $now,
    ): self {
        return new self($id, $clientId, $userId, $resource, $accessToken, $refreshToken, $now);
    }

    /** Refresh grant (RFC 6749 §6) with rotation: the presented refresh token is used up. */
    public function rotate(
        UuidInterface $clientId,
        ?string $resource,
        string $accessToken,
        string $refreshToken,
        \DateTimeImmutable $now,
    ): void {
        if ($this->revokedAt !== null || $now >= $this->refreshExpiresAt) {
            throw OAuthException::invalidGrant('The refresh token is expired or revoked');
        }
        if (!$this->clientId->equals($clientId)) {
            throw OAuthException::invalidGrant('The refresh token was issued to another client');
        }
        if ($resource !== null && $resource !== $this->resource) {
            throw OAuthException::invalidGrant('The refresh token was issued for another resource');
        }
        $this->setPair($accessToken, $refreshToken, $now);
    }

    public function accessTokenHash(): string
    {
        return $this->accessTokenHash;
    }

    /** False for an older refresh token of this connection: whoever presents it, the pair has leaked. */
    public function isCurrentRefreshToken(string $refreshTokenHash): bool
    {
        return hash_equals($this->refreshTokenHash, $refreshTokenHash);
    }

    public function allowsAccess(string $resource, \DateTimeImmutable $now): bool
    {
        return $this->revokedAt === null && $now < $this->accessExpiresAt && $this->resource === $resource;
    }

    /** @return bool whether last_used_at changed and the row needs saving */
    public function touch(\DateTimeImmutable $now): bool
    {
        if ($this->lastUsedAt !== null
            && $now->getTimestamp() - $this->lastUsedAt->getTimestamp() < self::TOUCH_INTERVAL_SECONDS) {
            return false;
        }
        $this->lastUsedAt = $now;

        return true;
    }

    public function revoke(\DateTimeImmutable $now): void
    {
        $this->revokedAt ??= $now;
    }

    public function isActive(\DateTimeImmutable $now): bool
    {
        return $this->revokedAt === null && $now < $this->refreshExpiresAt;
    }

    public function id(): UuidInterface
    {
        return $this->id;
    }

    public function clientId(): UuidInterface
    {
        return $this->clientId;
    }

    public function userId(): UuidInterface
    {
        return $this->userId;
    }

    public function resource(): string
    {
        return $this->resource;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function lastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }

    public function revokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function accessExpiresAt(): \DateTimeImmutable
    {
        return $this->accessExpiresAt;
    }

    private function setPair(string $accessToken, string $refreshToken, \DateTimeImmutable $now): void
    {
        $family = OAuthSecret::refreshFamily($refreshToken)
            ?? throw new \InvalidArgumentException('The refresh token has no family');
        $familyHash = OAuthSecret::hash($family);
        if ($this->refreshFamilyHash !== null && !hash_equals($this->refreshFamilyHash, $familyHash)) {
            throw new \InvalidArgumentException('A rotated refresh token keeps the family of the connection');
        }
        $this->refreshFamilyHash = $familyHash;
        $this->accessTokenHash = OAuthSecret::hash($accessToken);
        $this->accessExpiresAt = $now->modify(self::ACCESS_LIFETIME);
        $this->refreshTokenHash = OAuthSecret::hash($refreshToken);
        $this->refreshExpiresAt = $now->modify(self::REFRESH_LIFETIME);
    }
}
