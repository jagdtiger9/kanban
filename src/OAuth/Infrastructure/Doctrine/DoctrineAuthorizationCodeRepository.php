<?php

declare(strict_types=1);

namespace App\OAuth\Infrastructure\Doctrine;

use App\OAuth\Domain\Entity\AuthorizationCode;
use App\OAuth\Domain\Repository\AuthorizationCodeRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * @extends ServiceEntityRepository<AuthorizationCode>
 */
#[AsAlias(AuthorizationCodeRepository::class)]
final class DoctrineAuthorizationCodeRepository extends ServiceEntityRepository implements AuthorizationCodeRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuthorizationCode::class);
    }

    public function save(AuthorizationCode $code): void
    {
        $em = $this->getEntityManager();
        $em->persist($code);
        $em->flush();
    }

    public function findByHashForUpdate(string $codeHash): ?AuthorizationCode
    {
        return $this->find($codeHash, LockMode::PESSIMISTIC_WRITE);
    }

    public function deleteCreatedBefore(\DateTimeImmutable $moment): int
    {
        return (int)$this->createQueryBuilder('c')
            ->delete()
            ->where('c.createdAt < :moment')
            ->setParameter('moment', $moment, 'datetimetz_micro')
            ->getQuery()
            ->execute();
    }
}
