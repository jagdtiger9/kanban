<?php

declare(strict_types=1);

namespace App\Wiki\Application\MessageHandler;

use App\Wiki\Application\Message\Query\SuggestWikiTargetsQuery;
use App\Wiki\Domain\Repository\WikiArticleRepository;
use App\Wiki\Domain\Repository\WikiBlockRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SuggestWikiTargetsQueryHandler
{
    private const int LIMIT = 10;

    public function __construct(
        private WikiArticleRepository $articleRepository,
        private WikiBlockRepository $blockRepository,
    ) {
    }

    /**
     * @return list<array{slug: string, title: string}|array{blockId: string, previewText: string}>
     */
    public function __invoke(SuggestWikiTargetsQuery $query): array
    {
        if ($query->slug !== null) {
            $article = $this->articleRepository->findBySlug($query->slug);
            if ($article === null) {
                return [];
            }

            $suggestions = [];
            foreach (array_slice($this->blockRepository->searchByArticle($article->id(), $query->q), 0, self::LIMIT) as $block) {
                $suggestions[] = [
                    'blockId' => $block->blockId(),
                    'previewText' => $block->previewText(),
                ];
            }

            return $suggestions;
        }

        $suggestions = [];
        foreach (array_slice($this->articleRepository->findAll($query->q), 0, self::LIMIT) as $article) {
            $suggestions[] = [
                'slug' => $article->slug(),
                'title' => $article->title(),
            ];
        }

        return $suggestions;
    }
}
