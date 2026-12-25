<?php

declare(strict_types=1);

namespace App\Tests\Unit\Wiki\Application\MessageHandler;

use App\Wiki\Application\Message\Command\ReindexWikiCommand;
use App\Wiki\Application\MessageHandler\ReindexWikiCommandHandler;
use App\Wiki\Domain\Entity\WikiArticle;
use App\Wiki\Domain\Entity\WikiBlock;
use App\Wiki\Domain\Entity\WikiLink;
use App\Wiki\Domain\Port\WikiPageStorage;
use App\Wiki\Domain\Repository\WikiArticleRepository;
use App\Wiki\Domain\Repository\WikiBlockRepository;
use App\Wiki\Domain\Repository\WikiLinkRepository;
use App\Wiki\Domain\Service\WikiContentParser;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class ReindexWikiCommandHandlerTest extends TestCase
{
    private function handler(
        WikiArticleRepository $articles,
        WikiBlockRepository $blocks,
        WikiLinkRepository $links,
        WikiPageStorage $storage,
    ): ReindexWikiCommandHandler {
        return new ReindexWikiCommandHandler($articles, $blocks, $links, $storage, new WikiContentParser());
    }

    public function testCreatesArticlesAndIndexFromFiles(): void
    {
        $alphaFile = "# Alpha\n\nBody [[beta]]\n\nSentence ^first-block\n";
        $betaFile = "Body without heading\n";

        $storage = $this->createMock(WikiPageStorage::class);
        $storage->expects(self::once())->method('slugs')->willReturn(['alpha', 'beta']);
        $storage->method('read')->willReturnMap([
            ['alpha', $alphaFile],
            ['beta', $betaFile],
        ]);

        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->expects(self::once())->method('findAll')->willReturn([]);
        $savedArticles = [];
        $articles->expects(self::exactly(2))->method('save')->willReturnCallback(
            static function (WikiArticle $article) use (&$savedArticles): void {
                $savedArticles[$article->slug()] = $article;
            },
        );
        $articles->expects(self::never())->method('remove');

        $blocks = $this->createMock(WikiBlockRepository::class);
        $blocks->expects(self::never())->method('deleteByArticleId');
        $savedBlocks = [];
        $blocks->expects(self::once())->method('save')->willReturnCallback(
            static function (WikiBlock $block) use (&$savedBlocks): void {
                $savedBlocks[] = $block;
            },
        );

        $links = $this->createMock(WikiLinkRepository::class);
        $links->expects(self::never())->method('deleteByArticleId');
        $savedLinks = [];
        $links->expects(self::once())->method('save')->willReturnCallback(
            static function (WikiLink $link) use (&$savedLinks): void {
                $savedLinks[] = $link;
            },
        );

        $result = $this->handler($articles, $blocks, $links, $storage)->__invoke(new ReindexWikiCommand());

        self::assertSame(['created' => 2, 'updated' => 0, 'unchanged' => 0, 'removed' => 0], $result);
        self::assertSame(['alpha', 'beta'], array_keys($savedArticles));
        self::assertSame('Alpha', $savedArticles['alpha']->title());
        self::assertSame(hash('xxh3', $alphaFile), $savedArticles['alpha']->contentHash());
        self::assertSame('Beta', $savedArticles['beta']->title());
        self::assertSame(hash('xxh3', $betaFile), $savedArticles['beta']->contentHash());
        self::assertCount(1, $savedBlocks);
        self::assertTrue($savedBlocks[0]->articleId()->equals($savedArticles['alpha']->id()));
        self::assertSame('first-block', $savedBlocks[0]->blockId());
        self::assertCount(1, $savedLinks);
        self::assertTrue($savedLinks[0]->articleId()->equals($savedArticles['alpha']->id()));
        self::assertSame('beta', $savedLinks[0]->targetSlug());
        self::assertNull($savedLinks[0]->targetBlockId());
    }

    public function testUpdatesChangedArticleKeepsUnchangedTimestampsAndRebuildsIndex(): void
    {
        $sameFile = "# Same\n\nSame body ^same-block\n";
        $changedFile = "# Changed\n\nNew body [[same]]\n";
        $same = WikiArticle::create(Uuid::uuid4(), 'same', 'Same', hash('xxh3', $sameFile));
        $sameUpdatedAt = $same->updatedAt();
        $changed = WikiArticle::create(Uuid::uuid4(), 'changed', 'Old title', '0123456789abcdef');

        $storage = $this->createMock(WikiPageStorage::class);
        $storage->expects(self::once())->method('slugs')->willReturn(['same', 'changed']);
        $storage->method('read')->willReturnMap([
            ['same', $sameFile],
            ['changed', $changedFile],
        ]);

        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->expects(self::once())->method('findAll')->willReturn([$same, $changed]);
        $savedArticles = [];
        $articles->expects(self::once())->method('save')->willReturnCallback(
            static function (WikiArticle $article) use (&$savedArticles): void {
                $savedArticles[] = $article;
            },
        );
        $articles->expects(self::never())->method('remove');

        $blocks = $this->createMock(WikiBlockRepository::class);
        $deletedBlockArticleIds = [];
        $blocks->expects(self::exactly(2))->method('deleteByArticleId')->willReturnCallback(
            static function (UuidInterface $articleId) use (&$deletedBlockArticleIds): void {
                $deletedBlockArticleIds[] = $articleId->toString();
            },
        );
        $savedBlocks = [];
        $blocks->expects(self::once())->method('save')->willReturnCallback(
            static function (WikiBlock $block) use (&$savedBlocks): void {
                $savedBlocks[] = $block;
            },
        );

        $links = $this->createMock(WikiLinkRepository::class);
        $deletedLinkArticleIds = [];
        $links->expects(self::exactly(2))->method('deleteByArticleId')->willReturnCallback(
            static function (UuidInterface $articleId) use (&$deletedLinkArticleIds): void {
                $deletedLinkArticleIds[] = $articleId->toString();
            },
        );
        $savedLinks = [];
        $links->expects(self::once())->method('save')->willReturnCallback(
            static function (WikiLink $link) use (&$savedLinks): void {
                $savedLinks[] = $link;
            },
        );

        $result = $this->handler($articles, $blocks, $links, $storage)->__invoke(new ReindexWikiCommand());

        self::assertSame(['created' => 0, 'updated' => 1, 'unchanged' => 1, 'removed' => 0], $result);
        self::assertSame([$changed], $savedArticles);
        self::assertSame('Changed', $changed->title());
        self::assertSame(hash('xxh3', $changedFile), $changed->contentHash());
        self::assertSame($sameUpdatedAt, $same->updatedAt());
        self::assertSame([$same->id()->toString(), $changed->id()->toString()], $deletedBlockArticleIds);
        self::assertSame([$same->id()->toString(), $changed->id()->toString()], $deletedLinkArticleIds);
        self::assertCount(1, $savedBlocks);
        self::assertTrue($savedBlocks[0]->articleId()->equals($same->id()));
        self::assertSame('same-block', $savedBlocks[0]->blockId());
        self::assertCount(1, $savedLinks);
        self::assertTrue($savedLinks[0]->articleId()->equals($changed->id()));
        self::assertSame('same', $savedLinks[0]->targetSlug());
    }

    public function testPrunesArticlesWhoseFilesAreGone(): void
    {
        $keptFile = "# Kept\n\nKept body\n";
        $kept = WikiArticle::create(Uuid::uuid4(), 'kept', 'Kept', hash('xxh3', $keptFile));
        $gone = WikiArticle::create(Uuid::uuid4(), 'gone', 'Gone', '0123456789abcdef');

        $storage = $this->createMock(WikiPageStorage::class);
        $storage->expects(self::once())->method('slugs')->willReturn(['kept']);
        $storage->expects(self::once())->method('read')->with('kept')->willReturn($keptFile);

        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->expects(self::once())->method('findAll')->willReturn([$kept, $gone]);
        $articles->expects(self::never())->method('save');
        $removed = [];
        $articles->expects(self::once())->method('remove')->willReturnCallback(
            static function (WikiArticle $article) use (&$removed): void {
                $removed[] = $article;
            },
        );

        $blocks = $this->createMock(WikiBlockRepository::class);
        $deletedBlockArticleIds = [];
        $blocks->expects(self::exactly(2))->method('deleteByArticleId')->willReturnCallback(
            static function (UuidInterface $articleId) use (&$deletedBlockArticleIds): void {
                $deletedBlockArticleIds[] = $articleId->toString();
            },
        );
        $blocks->expects(self::never())->method('save');

        $links = $this->createMock(WikiLinkRepository::class);
        $links->expects(self::exactly(2))->method('deleteByArticleId');
        $links->expects(self::never())->method('save');

        $result = $this->handler($articles, $blocks, $links, $storage)->__invoke(new ReindexWikiCommand());

        self::assertSame(['created' => 0, 'updated' => 0, 'unchanged' => 1, 'removed' => 1], $result);
        self::assertSame([$gone], $removed);
        self::assertSame([$kept->id()->toString(), $gone->id()->toString()], $deletedBlockArticleIds);
    }
}
