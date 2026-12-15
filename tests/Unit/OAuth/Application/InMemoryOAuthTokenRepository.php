<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Application;

use App\OAuth\Domain\Entity\OAuthToken;
use App\OAuth\Domain\Repository\OAuthTokenRepository;
use Ramsey\Uuid\UuidInterface;

final class InMemoryOAuthTokenRepository implements OAuthTokenRepository
{
    /** @var array<string, OAuthToken> */
    public array $tokens = [];

    public function save(OAuthToken $token): void
    {
        $this->tokens[$token->id()->toString()] = $token;
    }

    public function touchLastUsed(UuidInterface $id, \DateTimeImmutable $now): void
    {
        // The store holds the same object the verifier already touched; nothing to write.
    }

    public function findById(UuidInterface $id): ?OAuthToken
    {
        return $this->tokens[$id->toString()] ?? null;
    }

    public function findByAccessHash(string $accessTokenHash): ?OAuthToken
    {
        return $this->findByField('accessTokenHash', $accessTokenHash);
    }

    public function findByRefreshFamilyForUpdate(string $refreshFamilyHash): ?OAuthToken
    {
        return $this->findByField('refreshFamilyHash', $refreshFamilyHash);
    }

    public function findByRefreshHashForUpdate(string $refreshTokenHash): ?OAuthToken
    {
        return $this->findByField('refreshTokenHash', $refreshTokenHash);
    }

    public function findActiveByUser(UuidInterface $userId, \DateTimeImmutable $now): array
    {
        return array_values(array_filter(
            $this->tokens,
            static fn(OAuthToken $t): bool => $t->userId()->equals($userId) && $t->isActive($now),
        ));
    }

    public function deleteInactive(\DateTimeImmutable $now): int
    {
        $before = count($this->tokens);
        $this->tokens = array_filter($this->tokens, static fn(OAuthToken $t): bool => $t->isActive($now));

        return $before - count($this->tokens);
    }

    public function deleteByUser(UuidInterface $userId): int
    {
        $before = count($this->tokens);
        $this->tokens = array_filter($this->tokens, static fn(OAuthToken $t): bool => !$t->userId()->equals($userId));

        return $before - count($this->tokens);
    }

    private function findByField(string $field, string $hash): ?OAuthToken
    {
        foreach ($this->tokens as $token) {
            if ((fn(): ?string => $this->{$field})->call($token) === $hash) {
                return $token;
            }
        }

        return null;
    }
}
