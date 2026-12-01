<?php

declare(strict_types=1);

namespace App\OAuth\Domain\Repository;

use App\OAuth\Domain\Entity\OAuthToken;
use Ramsey\Uuid\UuidInterface;

interface OAuthTokenRepository
{
    public function save(OAuthToken $token): void;

    public function findById(UuidInterface $id): ?OAuthToken;

    public function findByAccessHash(string $accessTokenHash): ?OAuthToken;

    public function findByRefreshHash(string $refreshTokenHash): ?OAuthToken;

    /**
     * Not revoked, refresh token not expired; newest first.
     *
     * @return list<OAuthToken>
     */
    public function findActiveByUser(UuidInterface $userId, \DateTimeImmutable $now): array;

    /** @return int how many were deleted: revoked, or with an expired refresh token */
    public function deleteInactive(\DateTimeImmutable $now): int;
}
