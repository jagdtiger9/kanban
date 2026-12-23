<?php

declare(strict_types=1);

namespace App\Board\Infrastructure\Doctrine;

use App\Board\Domain\Entity\Comment;
use App\Board\Domain\Repository\CommentRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * @extends ServiceEntityRepository<Comment>
 */
#[AsAlias(CommentRepository::class)]
final class DoctrineCommentRepository extends ServiceEntityRepository implements CommentRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Comment::class);
    }

    public function save(Comment $comment): void
    {
        $this->getEntityManager()->persist($comment);
    }

    public function findById(UuidInterface $id): ?Comment
    {
        return $this->findOneBy(['id' => $id]);
    }

    public function findByCard(UuidInterface $cardId): array
    {
        return $this->findBy(['cardId' => $cardId], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    public function remove(Comment $comment): void
    {
        $this->getEntityManager()->remove($comment);
    }

    public function nullifyAuthor(UuidInterface $userId): void
    {
        $this->getEntityManager()->createQuery(
            'UPDATE ' . Comment::class . ' c SET c.authorId = NULL WHERE c.authorId = :userId',
        )
            ->setParameter('userId', $userId, 'uuid')
            ->execute();
    }

    public function deleteByCards(array $cardIds): int
    {
        if ($cardIds === []) {
            return 0;
        }

        return (int)$this->createQueryBuilder('c')
            ->delete()
            ->where('c.cardId IN (:cardIds)')
            ->setParameter('cardIds', $cardIds)
            ->getQuery()
            ->execute();
    }
}
