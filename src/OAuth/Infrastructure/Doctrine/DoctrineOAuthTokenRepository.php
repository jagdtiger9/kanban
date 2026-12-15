<?php

declare(strict_types=1);

namespace App\OAuth\Infrastructure\Doctrine;

use App\OAuth\Domain\Entity\OAuthToken;
use App\OAuth\Domain\Repository\OAuthTokenRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * @extends ServiceEntityRepository<OAuthToken>
 */
#[AsAlias(OAuthTokenRepository::class)]
final class DoctrineOAuthTokenRepository extends ServiceEntityRepository implements OAuthTokenRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OAuthToken::class);
    }

    public function save(OAuthToken $token): void
    {
        $this->getEntityManager()->persist($token);
    }

    public function touchLastUsed(UuidInterface $id, \DateTimeImmutable $now): void
    {
        $this->getEntityManager()->createQuery(
            'UPDATE ' . OAuthToken::class . ' t SET t.lastUsedAt = :now WHERE t.id = :id',
        )
            ->setParameter('now', $now, 'datetimetz_micro')
            ->setParameter('id', $id, 'uuid')
            ->execute();
    }

    public function findById(UuidInterface $id): ?OAuthToken
    {
        return $this->find($id);
    }

    public function findByAccessHash(string $accessTokenHash): ?OAuthToken
    {
        return $this->findOneBy(['accessTokenHash' => $accessTokenHash]);
    }

    public function findByRefreshFamilyForUpdate(string $refreshFamilyHash): ?OAuthToken
    {
        return $this->findOneForUpdate('refreshFamilyHash', $refreshFamilyHash);
    }

    public function findByRefreshHashForUpdate(string $refreshTokenHash): ?OAuthToken
    {
        return $this->findOneForUpdate('refreshTokenHash', $refreshTokenHash);
    }

    public function findActiveByUser(UuidInterface $userId, \DateTimeImmutable $now): array
    {
        /** @var list<OAuthToken> $tokens */
        $tokens = $this->createQueryBuilder('t')
            ->where('t.userId = :userId')
            ->andWhere('t.revokedAt IS NULL')
            ->andWhere('t.refreshExpiresAt > :now')
            ->setParameter('userId', $userId, 'uuid')
            ->setParameter('now', $now, 'datetimetz_micro')
            ->orderBy('t.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        return $tokens;
    }

    public function deleteInactive(\DateTimeImmutable $now): int
    {
        return (int)$this->createQueryBuilder('t')
            ->delete()
            ->where('t.revokedAt IS NOT NULL')
            ->orWhere('t.refreshExpiresAt <= :now')
            ->setParameter('now', $now, 'datetimetz_micro')
            ->getQuery()
            ->execute();
    }

    public function deleteByUser(UuidInterface $userId): int
    {
        return (int)$this->createQueryBuilder('t')
            ->delete()
            ->where('t.userId = :userId')
            ->setParameter('userId', $userId, 'uuid')
            ->getQuery()
            ->execute();
    }

    private function findOneForUpdate(string $field, string $hash): ?OAuthToken
    {
        /** @var OAuthToken|null $token */
        $token = $this->createQueryBuilder('t')
            ->where(sprintf('t.%s = :hash', $field))
            ->setParameter('hash', $hash)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();

        return $token;
    }
}
