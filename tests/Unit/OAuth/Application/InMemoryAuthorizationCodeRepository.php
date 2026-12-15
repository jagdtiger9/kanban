<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Application;

use App\OAuth\Domain\Entity\AuthorizationCode;
use App\OAuth\Domain\Repository\AuthorizationCodeRepository;
use Ramsey\Uuid\UuidInterface;

final class InMemoryAuthorizationCodeRepository implements AuthorizationCodeRepository
{
    /** @var list<AuthorizationCode> */
    public array $codes = [];

    public function save(AuthorizationCode $code): void
    {
        if (!in_array($code, $this->codes, true)) {
            $this->codes[] = $code;
        }
    }

    public function findByHashForUpdate(string $codeHash): ?AuthorizationCode
    {
        foreach ($this->codes as $code) {
            // the hash has no getter: the domain never needs to hand it out
            if ((fn(): string => $this->codeHash)->call($code) === $codeHash) {
                return $code;
            }
        }

        return null;
    }

    public function deleteCreatedBefore(\DateTimeImmutable $moment): int
    {
        $before = count($this->codes);
        $this->codes = array_values(array_filter($this->codes, static fn(AuthorizationCode $c): bool => $c->createdAt() >= $moment));

        return $before - count($this->codes);
    }

    public function deleteByUser(UuidInterface $userId): int
    {
        $before = count($this->codes);
        $this->codes = array_values(array_filter($this->codes, static fn(AuthorizationCode $c): bool => !$c->userId()->equals($userId)));

        return $before - count($this->codes);
    }
}
