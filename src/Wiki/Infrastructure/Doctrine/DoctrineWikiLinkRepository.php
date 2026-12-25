<?php

declare(strict_types=1);

namespace App\Wiki\Infrastructure\Doctrine;

use App\Wiki\Domain\Entity\WikiArticle;
use App\Wiki\Domain\Entity\WikiLink;
use App\Wiki\Domain\Repository\WikiLinkRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * @extends ServiceEntityRepository<WikiLink>
 */
#[AsAlias(WikiLinkRepository::class)]
final class DoctrineWikiLinkRepository extends ServiceEntityRepository implements WikiLinkRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WikiLink::class);
    }

    public function findByArticleId(UuidInterface $articleId): array
    {
        /** @var list<WikiLink> */
        return $this->createQueryBuilder('l')
            ->where('l.articleId = :articleId')
            ->setParameter('articleId', $articleId, 'uuid')
            ->orderBy('l.targetSlug', 'ASC')
            ->addOrderBy('l.targetBlockId', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findBacklinks(string $targetSlug): array
    {
        /** @var list<WikiArticle> */
        return $this->createQueryBuilder('l')
            ->select('DISTINCT a')
            ->join(WikiArticle::class, 'a', 'WITH', 'a.id = l.articleId')
            ->where('l.targetSlug = :slug')
            ->setParameter('slug', $targetSlug)
            ->orderBy('a.title', 'ASC')
            ->addOrderBy('a.slug', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function deleteByArticleId(UuidInterface $articleId): void
    {
        $this->createQueryBuilder('l')
            ->delete()
            ->where('l.articleId = :articleId')
            ->setParameter('articleId', $articleId, 'uuid')
            ->getQuery()
            ->execute();
    }

    public function save(WikiLink $link): void
    {
        $this->getEntityManager()->persist($link);
    }
}
