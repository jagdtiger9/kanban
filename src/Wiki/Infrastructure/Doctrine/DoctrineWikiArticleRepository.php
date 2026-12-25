<?php

declare(strict_types=1);

namespace App\Wiki\Infrastructure\Doctrine;

use App\Wiki\Domain\Entity\WikiArticle;
use App\Wiki\Domain\Repository\WikiArticleRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * @extends ServiceEntityRepository<WikiArticle>
 */
#[AsAlias(WikiArticleRepository::class)]
final class DoctrineWikiArticleRepository extends ServiceEntityRepository implements WikiArticleRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WikiArticle::class);
    }

    public function findBySlug(string $slug): ?WikiArticle
    {
        return $this->findOneBy(['slug' => $slug]);
    }

    public function findAll(?string $q = null): array
    {
        $qb = $this->createQueryBuilder('a')
            ->orderBy('a.title', 'ASC')
            ->addOrderBy('a.slug', 'ASC');

        $term = strtolower(trim($q ?? ''));
        if ($term !== '') {
            $qb->where('LOWER(a.slug) LIKE :term OR LOWER(a.title) LIKE :term')
                ->setParameter('term', '%' . addcslashes($term, '%_') . '%');
        }

        /** @var list<WikiArticle> */
        return $qb->getQuery()->getResult();
    }

    public function existsBySlug(string $slug): bool
    {
        $count = $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->where('a.slug = :slug')
            ->setParameter('slug', $slug)
            ->getQuery()
            ->getSingleScalarResult();

        return (int)$count > 0;
    }

    public function findExistingSlugs(array $slugs): array
    {
        if ($slugs === []) {
            return [];
        }

        $existing = $this->createQueryBuilder('a')
            ->select('a.slug')
            ->where('a.slug IN (:slugs)')
            ->setParameter('slugs', $slugs)
            ->orderBy('a.slug', 'ASC')
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_map(static fn(mixed $slug): string => (string)$slug, $existing));
    }

    public function save(WikiArticle $article): void
    {
        $this->getEntityManager()->persist($article);
    }

    public function remove(WikiArticle $article): void
    {
        $this->getEntityManager()->remove($article);
    }
}
