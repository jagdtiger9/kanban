<?php

declare(strict_types=1);

namespace App\Wiki\Infrastructure\Doctrine;

use App\Wiki\Domain\Entity\WikiBlock;
use App\Wiki\Domain\Repository\WikiBlockRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * @extends ServiceEntityRepository<WikiBlock>
 */
#[AsAlias(WikiBlockRepository::class)]
final class DoctrineWikiBlockRepository extends ServiceEntityRepository implements WikiBlockRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WikiBlock::class);
    }

    public function findByArticleId(UuidInterface $articleId): array
    {
        /** @var list<WikiBlock> */
        return $this->createQueryBuilder('b')
            ->where('b.articleId = :articleId')
            ->setParameter('articleId', $articleId, 'uuid')
            ->orderBy('b.blockId', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function searchByArticle(UuidInterface $articleId, string $q): array
    {
        $term = strtolower(trim($q));
        if ($term === '') {
            return $this->findByArticleId($articleId);
        }

        /** @var list<WikiBlock> */
        return $this->createQueryBuilder('b')
            ->where('b.articleId = :articleId')
            ->andWhere('(LOWER(b.blockId) LIKE :term OR LOWER(b.previewText) LIKE :term)')
            ->setParameter('articleId', $articleId, 'uuid')
            ->setParameter('term', '%' . addcslashes($term, '%_') . '%')
            ->orderBy('b.blockId', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function deleteByArticleId(UuidInterface $articleId): void
    {
        $this->createQueryBuilder('b')
            ->delete()
            ->where('b.articleId = :articleId')
            ->setParameter('articleId', $articleId, 'uuid')
            ->getQuery()
            ->execute();
    }

    public function save(WikiBlock $block): void
    {
        $this->getEntityManager()->persist($block);
    }
}
