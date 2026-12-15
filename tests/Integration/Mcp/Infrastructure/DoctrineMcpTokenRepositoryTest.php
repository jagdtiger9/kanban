<?php

declare(strict_types=1);

namespace App\Tests\Integration\Mcp\Infrastructure;

use App\Mcp\Domain\Repository\McpTokenRepository;
use App\Mcp\Domain\ValueObject\McpToken;
use App\Tests\Integration\DatabaseTestCase;
use Ramsey\Uuid\Uuid;

final class DoctrineMcpTokenRepositoryTest extends DatabaseTestCase
{
    public function testUnknownUserHasNoToken(): void
    {
        self::assertNull($this->repo(McpTokenRepository::class)->findByUser(Uuid::uuid4()));
    }

    public function testSavedTokenIsFound(): void
    {
        $repository = $this->repo(McpTokenRepository::class);
        $userId = Uuid::uuid4();
        $repository->save(new McpToken($userId, McpToken::hashSecret('secret'), new \DateTimeImmutable('2026-12-01T10:00:00+00:00')));
        $this->em()->flush();
        $this->em()->clear();

        $found = $repository->findByUser($userId);

        self::assertNotNull($found);
        self::assertTrue($found->matches('secret', new \DateTimeImmutable('2026-11-30')));
        self::assertEquals(new \DateTimeImmutable('2026-12-01T10:00:00+00:00'), $found->expiresAt);
    }

    public function testNewTokenReplacesTheOldOne(): void
    {
        $repository = $this->repo(McpTokenRepository::class);
        $userId = Uuid::uuid4();
        $repository->save(new McpToken($userId, McpToken::hashSecret('old'), new \DateTimeImmutable('2026-12-01')));
        $this->em()->flush();
        $this->em()->clear();
        $repository->save(new McpToken($userId, McpToken::hashSecret('new'), new \DateTimeImmutable('2027-01-01')));
        $this->em()->flush();
        $this->em()->clear();

        $found = $repository->findByUser($userId);

        self::assertNotNull($found);
        self::assertTrue($found->matches('new', new \DateTimeImmutable('2026-12-15')));
        self::assertFalse($found->matches('old', new \DateTimeImmutable('2026-11-30')));
    }

    public function testRemoveDeletesOnlyThatUsersToken(): void
    {
        $repository = $this->repo(McpTokenRepository::class);
        $userId = Uuid::uuid4();
        $otherUserId = Uuid::uuid4();
        $repository->save(new McpToken($userId, McpToken::hashSecret('secret'), new \DateTimeImmutable('2026-12-01')));
        $repository->save(new McpToken($otherUserId, McpToken::hashSecret('secret'), new \DateTimeImmutable('2026-12-01')));
        $this->em()->flush();
        $this->em()->clear();

        $repository->remove($userId);

        self::assertNull($repository->findByUser($userId));
        self::assertNotNull($repository->findByUser($otherUserId));
    }
}
