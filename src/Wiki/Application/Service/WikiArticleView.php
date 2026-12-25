<?php

declare(strict_types=1);

namespace App\Wiki\Application\Service;

use App\Wiki\Domain\Entity\WikiArticle;
use App\Wiki\Domain\Repository\WikiArticleRepository;
use App\Wiki\Domain\Repository\WikiBlockRepository;
use App\Wiki\Domain\Repository\WikiLinkRepository;
use App\Wiki\Domain\ValueObject\WikiDocument;
use App\Wiki\Domain\ValueObject\WikiLinkData;

final readonly class WikiArticleView
{
    public function __construct(
        private WikiArticleRepository $articleRepository,
        private WikiBlockRepository $blockRepository,
        private WikiLinkRepository $linkRepository,
    ) {
    }

    /**
     * @return array{
     *     slug: string,
     *     title: string,
     *     content: string,
     *     contentHash: string,
     *     createdAt: string,
     *     updatedAt: string,
     *     backlinks: list<array{slug: string, title: string}>,
     *     resolvedTargets: array<string, bool>,
     * }
     */
    public function build(WikiArticle $article, WikiDocument $document): array
    {
        $backlinks = array_map(
            static fn(WikiArticle $source): array => [
                'slug' => $source->slug(),
                'title' => $source->title(),
            ],
            $this->linkRepository->findBacklinks($article->slug()),
        );

        return [
            'slug' => $article->slug(),
            'title' => $document->title(),
            'content' => $document->content(),
            'contentHash' => $document->contentHash(),
            'createdAt' => $article->createdAt()->format(\DateTimeInterface::ATOM),
            'updatedAt' => $article->updatedAt()->format(\DateTimeInterface::ATOM),
            'backlinks' => $backlinks,
            'resolvedTargets' => $this->resolvedTargets($article, $document),
        ];
    }

    /** @return array<string, bool> */
    private function resolvedTargets(WikiArticle $article, WikiDocument $document): array
    {
        /** @var array<string, WikiLinkData> $linksByKey */
        $linksByKey = [];
        foreach ($document->links() as $link) {
            $linksByKey[self::linkKey($link)] = $link;
        }
        if ($linksByKey === []) {
            return [];
        }

        $otherSlugs = [];
        foreach ($linksByKey as $link) {
            if ($link->targetSlug !== null && $link->targetSlug !== $article->slug()) {
                $otherSlugs[$link->targetSlug] = true;
            }
        }
        $existingSlugs = [];
        if ($otherSlugs !== []) {
            foreach ($this->articleRepository->findExistingSlugs(array_keys($otherSlugs)) as $slug) {
                $existingSlugs[$slug] = true;
            }
        }
        $existingSlugs[$article->slug()] = true;

        $currentBlocks = [];
        foreach ($document->blocks() as $block) {
            $currentBlocks[$block->blockId] = true;
        }

        $blocksBySlug = [];
        $resolved = [];
        foreach ($linksByKey as $key => $link) {
            if ($link->targetSlug === null) {
                $resolved[$key] = isset($currentBlocks[$link->targetBlockId ?? '']);
                continue;
            }
            if (!isset($existingSlugs[$link->targetSlug])) {
                $resolved[$key] = false;
                continue;
            }
            $blockId = $link->targetBlockId;
            if ($blockId === null) {
                $resolved[$key] = true;
                continue;
            }
            if ($link->targetSlug === $article->slug()) {
                $resolved[$key] = isset($currentBlocks[$blockId]);
                continue;
            }
            if (!isset($blocksBySlug[$link->targetSlug])) {
                $blocksBySlug[$link->targetSlug] = $this->blockIdsFor($link->targetSlug);
            }
            $resolved[$key] = isset($blocksBySlug[$link->targetSlug][$blockId]);
        }

        return $resolved;
    }

    /** @return array<string, true> */
    private function blockIdsFor(string $slug): array
    {
        $target = $this->articleRepository->findBySlug($slug);
        if ($target === null) {
            return [];
        }

        $blockIds = [];
        foreach ($this->blockRepository->findByArticleId($target->id()) as $block) {
            $blockIds[$block->blockId()] = true;
        }

        return $blockIds;
    }

    private static function linkKey(WikiLinkData $link): string
    {
        if ($link->targetSlug === null) {
            return '#' . (string)$link->targetBlockId;
        }
        if ($link->targetBlockId === null) {
            return $link->targetSlug;
        }

        return $link->targetSlug . '#' . $link->targetBlockId;
    }
}
