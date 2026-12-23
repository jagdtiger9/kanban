<?php

declare(strict_types=1);

namespace App\Board\Infrastructure\Doctrine;

use App\Board\Domain\Entity\ColumnDailySetting;
use App\Board\Domain\Repository\ColumnDailySettingRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * @extends ServiceEntityRepository<ColumnDailySetting>
 */
#[AsAlias(ColumnDailySettingRepository::class)]
final class DoctrineColumnDailySettingRepository extends ServiceEntityRepository implements ColumnDailySettingRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ColumnDailySetting::class);
    }

    public function save(ColumnDailySetting $setting): void
    {
        $this->getEntityManager()->persist($setting);
    }

    public function findByUser(UuidInterface $userId): array
    {
        return $this->findBy(['userId' => $userId]);
    }

    public function findByUserAndColumn(UuidInterface $userId, UuidInterface $columnId): ?ColumnDailySetting
    {
        return $this->findOneBy(['userId' => $userId, 'columnId' => $columnId]);
    }

    public function remove(ColumnDailySetting $setting): void
    {
        $this->getEntityManager()->remove($setting);
    }

    public function deleteByUser(UuidInterface $userId): int
    {
        return (int)$this->createQueryBuilder('s')
            ->delete()
            ->where('s.userId = :userId')
            ->setParameter('userId', $userId, 'uuid')
            ->getQuery()
            ->execute();
    }
}
