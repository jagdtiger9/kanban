<?php

declare(strict_types=1);

namespace App\Board\Infrastructure\Doctrine;

use App\Board\Domain\Entity\ProjectView;
use App\Board\Domain\Repository\ProjectViewRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * @extends ServiceEntityRepository<ProjectView>
 */
#[AsAlias(ProjectViewRepository::class)]
final class DoctrineProjectViewRepository extends ServiceEntityRepository implements ProjectViewRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProjectView::class);
    }

    public function save(ProjectView $view): void
    {
        $this->getEntityManager()->persist($view);
    }

    public function findByUserAndProject(UuidInterface $userId, UuidInterface $projectId): ?ProjectView
    {
        return $this->findOneBy(['userId' => $userId, 'projectId' => $projectId]);
    }

    public function deleteByUser(UuidInterface $userId): void
    {
        $this->createQueryBuilder('v')
            ->delete()
            ->where('v.userId = :userId')
            ->setParameter('userId', $userId, 'uuid')
            ->getQuery()
            ->execute();
    }
}
