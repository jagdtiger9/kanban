<?php

declare(strict_types=1);

namespace App\Wiki\Application\MessageHandler;

use App\Wiki\Application\Message\Command\SaveWikiArticleCommand;
use App\Wiki\Application\Service\WikiArticleView;
use App\Wiki\Application\Service\WikiGuard;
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
final readonly class SaveWikiArticleCommandHandler
{
    public function __construct(
        private WikiArticleRepository $articleRepository,
        private WikiBlockRepository $blockRepository,
        private WikiLinkRepository $linkRepository,
        private WikiPageStorage $pageStorage,
        private WikiContentParser $parser,
        private WikiGuard $guard,
        private WikiArticleView $view,
    ) {
    }

    /**
     * @return array{created: bool, article: array<string, mixed>}
     */
    public function __invoke(SaveWikiArticleCommand $command): array
    {
        $this->guard->requireEditor(Uuid::fromString($command->actorId));

        $document = $this->parser->parse($command->title, $command->content);
        $article = $this->articleRepository->findBySlug($command->slug);
        $created = $article === null;
        if ($article === null) {
            $article = WikiArticle::create(
                Uuid::uuid4(),
                $command->slug,
                $document->title(),
                $document->contentHash(),
                $command->expectedHash,
            );
        } else {
            $article->revise($command->expectedHash, $document->title(), $document->contentHash());
        }

        $this->pageStorage->write($command->slug, $document->fileContents());
        $this->articleRepository->save($article);
        if (!$created) {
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

        return ['created' => $created, 'article' => $this->view->build($article, $document)];
    }
}
