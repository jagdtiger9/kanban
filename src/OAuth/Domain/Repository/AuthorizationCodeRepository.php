<?php

declare(strict_types=1);

namespace App\OAuth\Domain\Repository;

use App\OAuth\Domain\Entity\AuthorizationCode;
use Ramsey\Uuid\UuidInterface;

interface AuthorizationCodeRepository
{
    public function save(AuthorizationCode $code): void;

    /**
     * Locks the row until the transaction ends, so two concurrent exchanges of one code
     * cannot both see it unused.
     */
    public function findByHashForUpdate(string $codeHash): ?AuthorizationCode;

    /** @return int how many were deleted */
    public function deleteCreatedBefore(\DateTimeImmutable $moment): int;

    /** @return int how many were deleted */
    public function deleteByUser(UuidInterface $userId): int;
}
