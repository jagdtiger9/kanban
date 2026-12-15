<?php

declare(strict_types=1);

namespace App\Tests\Integration\OAuth\Infrastructure;

use App\OAuth\Domain\Entity\AuthorizationCode;
use App\OAuth\Domain\Repository\AuthorizationCodeRepository;
use App\OAuth\Domain\ValueObject\OAuthSecret;
use App\Tests\Integration\DatabaseTestCase;
use Ramsey\Uuid\Uuid;

final class DoctrineAuthorizationCodeRepositoryTest extends DatabaseTestCase
{
    private const string CHALLENGE = 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM';

    private AuthorizationCodeRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = $this->repo(AuthorizationCodeRepository::class);
    }

    public function testDeleteByUserRemovesOnlyThatUsersCodes(): void
    {
        $userId = Uuid::uuid4();
        $otherUserId = Uuid::uuid4();
        $clientId = Uuid::uuid4();
        $now = new \DateTimeImmutable();
        $this->repo->save(
            AuthorizationCode::issue(
                'code-a',
                $clientId,
                $userId,
                'https://client.example/cb',
                self::CHALLENGE,
                'kanban',
                $now,
            )
        );
        $this->repo->save(
            AuthorizationCode::issue(
                'code-b',
                $clientId,
                $userId,
                'https://client.example/cb',
                self::CHALLENGE,
                'kanban',
                $now,
            )
        );
        $this->repo->save(
            AuthorizationCode::issue(
                'code-c',
                $clientId,
                $otherUserId,
                'https://client.example/cb',
                self::CHALLENGE,
                'kanban',
                $now,
            )
        );
        $this->em()->flush();
        $this->em()->clear();

        $deleted = $this->repo->deleteByUser($userId);

        self::assertSame(2, $deleted);
        // findByHashForUpdate locks the row; in the app it always runs inside the bus transaction.
        $this->em()->beginTransaction();
        try {
            self::assertNull($this->repo->findByHashForUpdate(OAuthSecret::hash('code-a')));
            self::assertNull($this->repo->findByHashForUpdate(OAuthSecret::hash('code-b')));
            self::assertNotNull($this->repo->findByHashForUpdate(OAuthSecret::hash('code-c')));
        } finally {
            $this->em()->rollback();
        }
    }

    public function testDeleteByUserReturnsZeroForUnknownUser(): void
    {
        self::assertSame(0, $this->repo->deleteByUser(Uuid::uuid4()));
    }
}
