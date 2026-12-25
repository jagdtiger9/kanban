<?php

declare(strict_types=1);

namespace App\Wiki\Domain\Repository;

use App\Wiki\Domain\Entity\WikiArticle;

interface WikiArticleRepository
{
    public function findBySlug(string $slug): ?WikiArticle;

    /** @return list<WikiArticle> */
    public function findAll(?string $q = null): array;

    public function existsBySlug(string $slug): bool;

    /**
     * @param list<string> $slugs
     * @return list<string>
     */
    public function findExistingSlugs(array $slugs): array;

    public function save(WikiArticle $article): void;

    public function remove(WikiArticle $article): void;
}
