<?php

declare(strict_types=1);

namespace App\Chat\Infrastructure\Doctrine;

use App\Chat\Domain\Entity\ChatMessage;
use App\Chat\Domain\Repository\ChatMessageRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * @extends ServiceEntityRepository<ChatMessage>
 */
#[AsAlias(ChatMessageRepository::class)]
final class DoctrineChatMessageRepository extends ServiceEntityRepository implements ChatMessageRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChatMessage::class);
    }

    public function save(ChatMessage $message): void
    {
        $this->getEntityManager()->persist($message);
    }

    public function remove(ChatMessage $message): void
    {
        $this->getEntityManager()->remove($message);
    }

    public function findById(UuidInterface $id): ?ChatMessage
    {
        return $this->findOneBy(['id' => $id]);
    }

    public function findByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var list<ChatMessage> */
        return $this->createQueryBuilder('m')
            ->where('m.id IN (:ids)')
            ->setParameter('ids', array_map(static fn(UuidInterface $id): string => $id->toString(), $ids))
            ->getQuery()
            ->getResult();
    }

    public function findPageBefore(UuidInterface $projectId, ?ChatMessage $before, int $limit): array
    {
        $qb = $this->forProject($projectId)
            ->orderBy('m.createdAt', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->setMaxResults($limit);
        if ($before !== null) {
            $qb->andWhere('m.createdAt < :at OR (m.createdAt = :at AND m.id < :id)')
                ->setParameter('at', $before->createdAt(), 'datetimetz_micro')
                ->setParameter('id', $before->id(), 'uuid');
        }

        /** @var list<ChatMessage> $newestFirst */
        $newestFirst = $qb->getQuery()->getResult();

        return array_reverse($newestFirst);
    }

    public function findPageAfter(UuidInterface $projectId, ChatMessage $after, int $limit): array
    {
        /** @var list<ChatMessage> */
        return $this->forProject($projectId)
            ->andWhere('m.createdAt > :at OR (m.createdAt = :at AND m.id > :id)')
            ->setParameter('at', $after->createdAt(), 'datetimetz_micro')
            ->setParameter('id', $after->id(), 'uuid')
            ->orderBy('m.createdAt', 'ASC')
            ->addOrderBy('m.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findFirstUnread(UuidInterface $projectId, UuidInterface $userId, ?\DateTimeImmutable $since): ?ChatMessage
    {
        /** @var ChatMessage|null */
        return $this->unread($projectId, $userId, $since)
            ->orderBy('m.createdAt', 'ASC')
            ->addOrderBy('m.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function countUnread(UuidInterface $projectId, UuidInterface $userId, ?\DateTimeImmutable $since): int
    {
        return (int)$this->unread($projectId, $userId, $since)
            ->select('COUNT(m.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findCreatedBefore(UuidInterface $projectId, \DateTimeImmutable $before, int $limit): array
    {
        /** @var list<ChatMessage> */
        return $this->forProject($projectId)
            ->andWhere('m.createdAt < :before')
            ->setParameter('before', $before, 'datetimetz_micro')
            ->orderBy('m.createdAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function projectIdsWithMessages(): array
    {
        /** @var list<array{projectId: UuidInterface|string}> $rows */
        $rows = $this->createQueryBuilder('m')
            ->select('DISTINCT m.projectId AS projectId')
            ->getQuery()
            ->getArrayResult();

        return array_map(
            static fn(array $row): UuidInterface => $row['projectId'] instanceof UuidInterface
                ? $row['projectId']
                : Uuid::fromString($row['projectId']),
            $rows,
        );
    }

    public function findSince(\DateTimeImmutable $since, ?array $projectIds, int $limit): array
    {
        if ($projectIds === []) {
            return [];
        }

        $qb = $this->createQueryBuilder('m')
            ->where('m.createdAt > :since')
            ->setParameter('since', $since, 'datetimetz_micro')
            ->orderBy('m.createdAt', 'DESC')
            ->setMaxResults($limit);
        if ($projectIds !== null) {
            $qb->andWhere('m.projectId IN (:projectIds)')
                ->setParameter('projectIds', array_map(static fn(UuidInterface $id): string => $id->toString(), $projectIds));
        }

        /** @var list<ChatMessage> */
        return $qb->getQuery()->getResult();
    }

    public function allFileStorageKeys(): array
    {
        /** @var list<array{key: string}> $rows */
        $rows = $this->createQueryBuilder('m')
            ->select('m.fileStorageKey AS key')
            ->where('m.fileStorageKey IS NOT NULL')
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn(array $row): string => $row['key'], $rows);
    }

    private function forProject(UuidInterface $projectId): QueryBuilder
    {
        return $this->createQueryBuilder('m')
            ->where('m.projectId = :projectId')
            ->setParameter('projectId', $projectId, 'uuid');
    }

    private function unread(UuidInterface $projectId, UuidInterface $userId, ?\DateTimeImmutable $since): QueryBuilder
    {
        // a purged author (NULL) is someone else too
        $qb = $this->forProject($projectId)
            ->andWhere('m.authorId IS NULL OR m.authorId <> :userId')
            ->setParameter('userId', $userId, 'uuid');
        if ($since !== null) {
            $qb->andWhere('m.createdAt > :since')
                ->setParameter('since', $since, 'datetimetz_micro');
        }

        return $qb;
    }
}
