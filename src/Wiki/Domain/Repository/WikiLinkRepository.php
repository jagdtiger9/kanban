<?php

declare(strict_types=1);

namespace App\Wiki\Domain\Repository;

use App\Wiki\Domain\Entity\WikiArticle;
use App\Wiki\Domain\Entity\WikiLink;
use Ramsey\Uuid\UuidInterface;

interface WikiLinkRepository
{
    /** @return list<WikiLink> */
    public function findByArticleId(UuidInterface $articleId): array;

    /** @return list<WikiArticle> */
    public function findBacklinks(string $targetSlug): array;

    public function deleteByArticleId(UuidInterface $articleId): void;

    public function save(WikiLink $link): void;
}
