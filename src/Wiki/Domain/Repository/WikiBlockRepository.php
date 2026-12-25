<?php

declare(strict_types=1);

namespace App\Wiki\Domain\Repository;

use App\Wiki\Domain\Entity\WikiBlock;
use Ramsey\Uuid\UuidInterface;

interface WikiBlockRepository
{
    /** @return list<WikiBlock> */
    public function findByArticleId(UuidInterface $articleId): array;

    /** @return list<WikiBlock> */
    public function searchByArticle(UuidInterface $articleId, string $q): array;

    public function deleteByArticleId(UuidInterface $articleId): void;

    public function save(WikiBlock $block): void;
}
