<?php

declare(strict_types=1);

namespace App\User\Domain\Repository;

use App\User\Domain\Entity\User;
use Ramsey\Uuid\UuidInterface;

interface UserRepository
{
    public function save(User $user): void;

    public function remove(User $user): void;

    public function findById(UuidInterface $id): ?User;

    public function findByEmail(string $email): ?User;

    public function findByConfirmationTokenHash(string $tokenHash): ?User;

    public function findByPasswordResetTokenHash(string $tokenHash): ?User;

    /**
     * Never confirmed, not deleted, registered before the given moment, and with no
     * live confirmation or password reset link.
     *
     * @return list<User>
     */
    public function findPurgeableUnconfirmed(\DateTimeImmutable $createdBefore, \DateTimeImmutable $now): array;

    /**
     * Every user, alphabetically by display name, for the admin user list.
     *
     * @return list<User>
     */
    public function findAllOrderedByDisplayName(): array;

    /**
     * Case-insensitive substring match on email or display name,
     * ordered by display name, capped at 20 results.
     * Deleted users are never matched.
     *
     * @return list<User>
     */
    public function findBySearchTerm(string $term): array;

    /** @return list<string> non-null avatar storage keys, for media sweeps */
    public function allAvatarStorageKeys(): array;
}
