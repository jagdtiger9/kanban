<?php

declare(strict_types=1);

namespace App\Board\Infrastructure\Doctrine;

use App\Board\Domain\Entity\Card;
use App\Board\Domain\Repository\CardRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * @extends ServiceEntityRepository<Card>
 */
#[AsAlias(CardRepository::class)]
final class DoctrineCardRepository extends ServiceEntityRepository implements CardRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Card::class);
    }

    public function save(Card $card): void
    {
        $this->getEntityManager()->persist($card);
    }

    public function remove(Card $card): void
    {
        $this->getEntityManager()->remove($card);
    }

    public function findById(UuidInterface $id): ?Card
    {
        return $this->findOneBy(['id' => $id]);
    }

    public function findByColumn(UuidInterface $columnId): array
    {
        return $this->findBy(['columnId' => $columnId], ['position' => 'ASC']);
    }

    public function findActiveByColumns(array $columnIds, bool $recurringOnly = false): array
    {
        if ($columnIds === []) {
            return [];
        }
        $qb = $this->createQueryBuilder('c')
            ->addSelect('a')
            ->leftJoin('c.assignees', 'a')
            ->where('c.columnId IN (:columnIds)')
            ->andWhere('c.archivedAt IS NULL')
            ->andWhere('c.completedAt IS NULL')
            ->andWhere('c.isDraft = false')
            ->setParameter('columnIds', $columnIds)
            ->orderBy('c.position', 'ASC');

        if ($recurringOnly) {
            $qb->andWhere('c.recurrence IS NOT NULL');
        }

        return $qb->getQuery()->getResult();
    }

    public function countByColumn(UuidInterface $columnId): int
    {
        return $this->count(['columnId' => $columnId]);
    }

    public function findByAssignee(UuidInterface $userId): array
    {
        return $this->createQueryBuilder('c')
            ->join('c.assignees', 'a')
            ->where('a.id = :userId')
            ->setParameter('userId', $userId, 'uuid')
            ->getQuery()
            ->getResult();
    }

    public function nullifyCreator(UuidInterface $userId): void
    {
        $this->getEntityManager()->createQuery(
            'UPDATE ' . Card::class . ' c SET c.creatorId = NULL WHERE c.creatorId = :userId',
        )
            ->setParameter('userId', $userId, 'uuid')
            ->execute();
    }

    public function findDraftsByCreator(UuidInterface $userId): array
    {
        return $this->findBy(['creatorId' => $userId, 'isDraft' => true]);
    }

    public function findArchivedInvolving(UuidInterface $userId, array $columnIds, int $limit): array
    {
        if ($columnIds === []) {
            return [];
        }
        // assignees through a subquery: a fetch join would break setMaxResults
        $assigned = $this->getEntityManager()->createQueryBuilder()
            ->select('ac.id')
            ->from(Card::class, 'ac')
            ->join('ac.assignees', 'aa')
            ->where('aa.id = :userId')
            ->getDQL();

        return $this->createQueryBuilder('c')
            ->where('c.columnId IN (:columnIds)')
            ->andWhere('c.archivedAt IS NOT NULL')
            ->andWhere("c.executorId = :userId OR c.creatorId = :userId OR c.id IN ($assigned)")
            ->setParameter('columnIds', $columnIds)
            ->setParameter('userId', $userId, 'uuid')
            ->orderBy('c.archivedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
