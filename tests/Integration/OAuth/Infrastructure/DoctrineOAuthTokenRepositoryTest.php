<?php

declare(strict_types=1);

namespace App\Tests\Integration\OAuth\Infrastructure;

use App\OAuth\Domain\Entity\OAuthToken;
use App\OAuth\Domain\Repository\OAuthTokenRepository;
use App\OAuth\Domain\ValueObject\OAuthSecret;
use App\Tests\Integration\DatabaseTestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class DoctrineOAuthTokenRepositoryTest extends DatabaseTestCase
{
    private OAuthTokenRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = $this->repo(OAuthTokenRepository::class);
    }

    public function testDeleteByUserRemovesOnlyThatUsersTokens(): void
    {
        $userId = Uuid::uuid4();
        $otherUserId = Uuid::uuid4();
        $clientId = Uuid::uuid4();
        $now = new \DateTimeImmutable();
        $a = $this->issue($clientId, $userId, $now);
        $b = $this->issue($clientId, $userId, $now);
        $c = $this->issue($clientId, $otherUserId, $now);
        $this->repo->save($a);
        $this->repo->save($b);
        $this->repo->save($c);
        $this->em()->flush();
        $this->em()->clear();

        $deleted = $this->repo->deleteByUser($userId);

        self::assertSame(2, $deleted);
        self::assertNull($this->repo->findById($a->id()));
        self::assertNull($this->repo->findById($b->id()));
        self::assertNotNull($this->repo->findById($c->id()));
    }

    public function testDeleteByUserReturnsZeroForUnknownUser(): void
    {
        self::assertSame(0, $this->repo->deleteByUser(Uuid::uuid4()));
    }

    private function issue(UuidInterface $clientId, UuidInterface $userId, \DateTimeImmutable $now): OAuthToken
    {
        return OAuthToken::issue(
            Uuid::uuid4(),
            $clientId,
            $userId,
            'kanban',
            OAuthSecret::generate('oat_'),
            OAuthSecret::generateRefresh(OAuthSecret::generateRefreshFamily()),
            $now,
        );
    }
}
