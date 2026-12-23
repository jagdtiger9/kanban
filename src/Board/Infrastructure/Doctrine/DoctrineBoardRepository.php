<?php

declare(strict_types=1);

namespace App\Board\Infrastructure\Doctrine;

use App\Board\Domain\Entity\Board;
use App\Board\Domain\Repository\BoardRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * @extends ServiceEntityRepository<Board>
 */
#[AsAlias(BoardRepository::class)]
final class DoctrineBoardRepository extends ServiceEntityRepository implements BoardRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Board::class);
    }

    public function save(Board $board): void
    {
        $this->getEntityManager()->persist($board);
    }

    public function findById(UuidInterface $id): ?Board
    {
        return $this->findOneBy(['id' => $id]);
    }

    public function findByProject(UuidInterface $projectId): ?Board
    {
        return $this->findOneBy(['projectId' => $projectId]);
    }

    public function findByProjects(array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }
        $boards = $this->createQueryBuilder('b')
            ->where('b.projectId IN (:projectIds)')
            ->setParameter('projectIds', $projectIds)
            ->getQuery()
            ->getResult();

        $byProject = [];
        foreach ($boards as $board) {
            $byProject[(string) $board->projectId()] = $board;
        }

        return $byProject;
    }
}
