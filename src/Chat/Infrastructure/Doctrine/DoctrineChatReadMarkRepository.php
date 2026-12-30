<?php

declare(strict_types=1);

namespace App\Chat\Infrastructure\Doctrine;

use App\Chat\Domain\Entity\ChatReadMark;
use App\Chat\Domain\Repository\ChatReadMarkRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * @extends ServiceEntityRepository<ChatReadMark>
 */
#[AsAlias(ChatReadMarkRepository::class)]
final class DoctrineChatReadMarkRepository extends ServiceEntityRepository implements ChatReadMarkRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChatReadMark::class);
    }

    public function save(ChatReadMark $mark): void
    {
        $this->getEntityManager()->persist($mark);
    }

    public function findFor(UuidInterface $projectId, UuidInterface $userId): ?ChatReadMark
    {
        return $this->findOneBy(['projectId' => $projectId, 'userId' => $userId]);
    }
}
