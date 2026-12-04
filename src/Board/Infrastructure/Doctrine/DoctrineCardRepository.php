<?php

declare(strict_types=1);

namespace App\Board\Infrastructure\Doctrine;

use App\Board\Domain\Entity\Card;
use App\Board\Domain\Repository\CardRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(CardRepository::class)]
final class DoctrineCardRepository extends ServiceEntityRepository implements CardRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Card::class);
    }

    public function save(Card $card): void
    {
        $em = $this->getEntityManager();
        $em->persist($card);
        $em->flush();
    }

    public function remove(Card $card): void
    {
        $em = $this->getEntityManager();
        $em->remove($card);
        $em->flush();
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
}
