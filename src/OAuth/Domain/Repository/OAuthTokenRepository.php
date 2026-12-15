<?php

declare(strict_types=1);

namespace App\OAuth\Domain\Repository;

use App\OAuth\Domain\Entity\OAuthToken;
use Ramsey\Uuid\UuidInterface;

interface OAuthTokenRepository
{
    public function save(OAuthToken $token): void;

    /**
     * Writes the last-used timestamp immediately — the bearer-token authenticator runs
     * outside the command bus, so the unit of work would never flush a save().
     */
    public function touchLastUsed(UuidInterface $id, \DateTimeImmutable $now): void;

    public function findById(UuidInterface $id): ?OAuthToken;

    public function findByAccessHash(string $accessTokenHash): ?OAuthToken;

    /**
     * The connection of this refresh token family. Locks the row until the transaction ends,
     * so concurrent refreshes are serialized.
     */
    public function findByRefreshFamilyForUpdate(string $refreshFamilyHash): ?OAuthToken;

    /**
     * The connection whose current refresh token has this hash — for tokens issued before
     * families existed. Locks the row like findByRefreshFamilyForUpdate().
     */
    public function findByRefreshHashForUpdate(string $refreshTokenHash): ?OAuthToken;

    /**
     * Not revoked, refresh token not expired; newest first.
     *
     * @return list<OAuthToken>
     */
    public function findActiveByUser(UuidInterface $userId, \DateTimeImmutable $now): array;

    /** @return int how many were deleted: revoked, or with an expired refresh token */
    public function deleteInactive(\DateTimeImmutable $now): int;

    /** @return int how many of the user's tokens were deleted */
    public function deleteByUser(UuidInterface $userId): int;
}
