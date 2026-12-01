<?php

declare(strict_types=1);

namespace App\OAuth\Domain\Repository;

use App\OAuth\Domain\Entity\AuthorizationCode;

interface AuthorizationCodeRepository
{
    public function save(AuthorizationCode $code): void;

    public function findByHash(string $codeHash): ?AuthorizationCode;

    /** @return int how many were deleted */
    public function deleteCreatedBefore(\DateTimeImmutable $moment): int;
}
