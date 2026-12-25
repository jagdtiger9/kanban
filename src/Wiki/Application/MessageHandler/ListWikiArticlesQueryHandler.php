<?php

declare(strict_types=1);

namespace App\Wiki\Application\MessageHandler;

use App\Wiki\Application\Message\Query\ListWikiArticlesQuery;
use App\Wiki\Domain\Entity\WikiArticle;
use App\Wiki\Domain\Repository\WikiArticleRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class ListWikiArticlesQueryHandler
{
    public function __construct(private WikiArticleRepository $articleRepository)
    {
    }

    /**
     * @return list<array{slug: string, title: string, updatedAt: string}>
     */
    public function __invoke(ListWikiArticlesQuery $query): array
    {
        return array_map(
            static fn(WikiArticle $article): array => [
                'slug' => $article->slug(),
                'title' => $article->title(),
                'updatedAt' => $article->updatedAt()->format(\DateTimeInterface::ATOM),
            ],
            $this->articleRepository->findAll($query->q),
        );
    }
}
