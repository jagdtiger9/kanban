<?php

declare(strict_types=1);

namespace App\Wiki\Application\MessageHandler;

use App\Wiki\Application\Message\Query\GetWikiArticleQuery;
use App\Wiki\Application\Service\WikiArticleView;
use App\Wiki\Domain\Exception\WikiArticleNotFoundException;
use App\Wiki\Domain\Port\WikiPageStorage;
use App\Wiki\Domain\Repository\WikiArticleRepository;
use App\Wiki\Domain\Service\WikiContentParser;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class GetWikiArticleQueryHandler
{
    public function __construct(
        private WikiArticleRepository $articleRepository,
        private WikiPageStorage $pageStorage,
        private WikiContentParser $parser,
        private WikiArticleView $view,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function __invoke(GetWikiArticleQuery $query): array
    {
        $article = $this->articleRepository->findBySlug($query->slug);
        if ($article === null) {
            throw new WikiArticleNotFoundException('Wiki article not found');
        }
        $fileContents = $this->pageStorage->read($query->slug);
        if ($fileContents === null) {
            throw new WikiArticleNotFoundException('Wiki article not found');
        }

        return $this->view->build($article, $this->parser->parseFile($query->slug, $fileContents));
    }
}
