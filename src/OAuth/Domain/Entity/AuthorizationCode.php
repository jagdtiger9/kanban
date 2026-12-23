<?php

declare(strict_types=1);

namespace App\OAuth\Domain\Entity;

use App\OAuth\Domain\Exception\OAuthException;
use App\OAuth\Domain\ValueObject\OAuthSecret;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * The one-time code handed to the client after "Allow". Lives a minute; a second exchange
 * of the same code means it leaked, so the tokens issued by the first one are revoked.
 */
#[ORM\Entity]
#[ORM\Table(name: 'oauth_authorization_codes')]
final class AuthorizationCode
{
    public const string LIFETIME = '+1 minute';

    #[ORM\Id]
    #[ORM\Column(length: 64)]
    private string $codeHash;

    #[ORM\Column(type: 'uuid')]
    private UuidInterface $clientId;

    #[ORM\Column(type: 'uuid')]
    private UuidInterface $userId;

    #[ORM\Column(type: 'text')]
    private string $redirectUri;

    #[ORM\Column(length: 128)]
    private string $codeChallenge;

    #[ORM\Column(type: 'text')]
    private string $resource;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(type: 'datetimetz_micro', nullable: true, columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private ?\DateTimeImmutable $usedAt = null;

    /** The connection created by the exchange, revoked if the code is replayed. */
    #[ORM\Column(type: 'uuid', nullable: true)]
    private ?UuidInterface $tokenId = null;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private \DateTimeImmutable $createdAt;

    private function __construct(
        string $codeHash,
        UuidInterface $clientId,
        UuidInterface $userId,
        string $redirectUri,
        string $codeChallenge,
        string $resource,
        \DateTimeImmutable $now,
    ) {
        $this->codeHash = $codeHash;
        $this->clientId = $clientId;
        $this->userId = $userId;
        $this->redirectUri = $redirectUri;
        $this->codeChallenge = $codeChallenge;
        $this->resource = $resource;
        $this->createdAt = $now;
        $this->expiresAt = $now->modify(self::LIFETIME);
    }

    public static function issue(
        string $code,
        UuidInterface $clientId,
        UuidInterface $userId,
        string $redirectUri,
        string $codeChallenge,
        string $resource,
        \DateTimeImmutable $now,
    ): self {
        return new self(OAuthSecret::hash($code), $clientId, $userId, $redirectUri, $codeChallenge, $resource, $now);
    }

    public function isUsed(): bool
    {
        return $this->usedAt !== null;
    }

    /**
     * Checks the exchange (RFC 6749 §4.1.3, RFC 7636 §4.6) and marks the code used. Every
     * failure is invalid_grant: the client learns nothing about which check failed.
     */
    public function redeem(
        UuidInterface $clientId,
        string $redirectUri,
        string $codeVerifier,
        ?string $resource,
        UuidInterface $tokenId,
        \DateTimeImmutable $now,
    ): void {
        if ($this->usedAt !== null) {
            throw OAuthException::invalidGrant('The authorization code was already used');
        }
        if ($now >= $this->expiresAt) {
            throw OAuthException::invalidGrant('The authorization code has expired');
        }
        if (!$this->clientId->equals($clientId) || $this->redirectUri !== $redirectUri) {
            throw OAuthException::invalidGrant('The authorization code was issued to another client or redirect URI');
        }
        if ($resource !== null && $resource !== $this->resource) {
            throw OAuthException::invalidGrant('The authorization code was issued for another resource');
        }
        if (!OAuthSecret::pkceMatches($codeVerifier, $this->codeChallenge)) {
            throw OAuthException::invalidGrant('code_verifier does not match code_challenge');
        }

        $this->usedAt = $now;
        $this->tokenId = $tokenId;
    }

    public function codeHash(): string
    {
        return $this->codeHash;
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

    public function tokenId(): ?UuidInterface
    {
        return $this->tokenId;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
