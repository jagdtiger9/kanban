<?php

declare(strict_types=1);

namespace App\Wiki\Application\MessageHandler;

use App\Wiki\Application\Message\Command\ReindexWikiCommand;
use App\Wiki\Domain\Entity\WikiArticle;
use App\Wiki\Domain\Entity\WikiBlock;
use App\Wiki\Domain\Entity\WikiLink;
use App\Wiki\Domain\Port\WikiPageStorage;
use App\Wiki\Domain\Repository\WikiArticleRepository;
use App\Wiki\Domain\Repository\WikiBlockRepository;
use App\Wiki\Domain\Repository\WikiLinkRepository;
use App\Wiki\Domain\Service\WikiContentParser;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class ReindexWikiCommandHandler
{
    public function __construct(
        private WikiArticleRepository $articleRepository,
        private WikiBlockRepository $blockRepository,
        private WikiLinkRepository $linkRepository,
        private WikiPageStorage $pageStorage,
        private WikiContentParser $parser,
    ) {
    }

    /**
     * @return array{created: int, updated: int, unchanged: int, removed: int}
     */
    public function __invoke(ReindexWikiCommand $command): array
    {
        $existingArticles = $this->articleRepository->findAll();
        $articlesBySlug = [];
        foreach ($existingArticles as $article) {
            $articlesBySlug[$article->slug()] = $article;
        }

        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'removed' => 0];
        $fileSlugs = [];
        foreach ($this->pageStorage->slugs() as $slug) {
            $contents = $this->pageStorage->read($slug);
            if ($contents === null) {
                continue;
            }
            $fileSlugs[$slug] = true;
            $document = $this->parser->parseFile($slug, $contents);
            $contentHash = hash('xxh3', $contents);
            $article = $articlesBySlug[$slug] ?? null;

            if ($article === null) {
                $article = WikiArticle::create(
                    Uuid::uuid4(),
                    $slug,
                    $document->title(),
                    $contentHash,
                );
                $this->articleRepository->save($article);
                $counts['created']++;
            } else {
                if ($article->contentHash() !== $contentHash) {
                    $article->revise($article->contentHash(), $document->title(), $contentHash);
                    $this->articleRepository->save($article);
                    $counts['updated']++;
                } else {
                    $counts['unchanged']++;
                }
                $this->blockRepository->deleteByArticleId($article->id());
                $this->linkRepository->deleteByArticleId($article->id());
            }

            foreach ($document->blocks() as $block) {
                $this->blockRepository->save(
                    WikiBlock::create(Uuid::uuid4(), $article->id(), $block->blockId, $block->previewText),
                );
            }
            foreach ($document->links() as $link) {
                $this->linkRepository->save(
                    WikiLink::create(Uuid::uuid4(), $article->id(), $link->targetSlug, $link->targetBlockId),
                );
            }
        }

        foreach ($existingArticles as $article) {
            if (isset($fileSlugs[$article->slug()])) {
                continue;
            }
            $this->blockRepository->deleteByArticleId($article->id());
            $this->linkRepository->deleteByArticleId($article->id());
            $this->articleRepository->remove($article);
            $counts['removed']++;
        }

        return $counts;
    }
}
