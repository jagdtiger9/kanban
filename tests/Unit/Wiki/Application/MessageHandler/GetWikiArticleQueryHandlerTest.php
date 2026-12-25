<?php

declare(strict_types=1);

namespace App\Tests\Unit\Wiki\Application\MessageHandler;

use App\Wiki\Application\Message\Query\GetWikiArticleQuery;
use App\Wiki\Application\MessageHandler\GetWikiArticleQueryHandler;
use App\Wiki\Application\Service\WikiArticleView;
use App\Wiki\Domain\Entity\WikiArticle;
use App\Wiki\Domain\Exception\WikiArticleNotFoundException;
use App\Wiki\Domain\Port\WikiPageStorage;
use App\Wiki\Domain\Repository\WikiArticleRepository;
use App\Wiki\Domain\Repository\WikiBlockRepository;
use App\Wiki\Domain\Repository\WikiLinkRepository;
use App\Wiki\Domain\Service\WikiContentParser;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class GetWikiArticleQueryHandlerTest extends TestCase
{
    private function handler(
        WikiArticleRepository $articles,
        WikiBlockRepository $blocks,
        WikiLinkRepository $links,
        WikiPageStorage $storage,
    ): GetWikiArticleQueryHandler {
        return new GetWikiArticleQueryHandler(
            $articles,
            $storage,
            new WikiContentParser(),
            new WikiArticleView($articles, $blocks, $links),
        );
    }

    public function testReadsContentFromDiskAndReturnsPayload(): void
    {
        $fileContents = "# Disk Title\n\nDisk body";
        $article = WikiArticle::create(Uuid::uuid4(), 'guide', 'Stale Index Title', hash('xxh3', 'old'));

        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->expects(self::once())->method('findBySlug')->with('guide')->willReturn($article);
        $articles->expects(self::never())->method('findExistingSlugs');

        $blocks = $this->createMock(WikiBlockRepository::class);
        $blocks->expects(self::never())->method('findByArticleId');

        $links = $this->createMock(WikiLinkRepository::class);
        $links->expects(self::once())->method('findBacklinks')->with('guide')->willReturn([]);

        $storage = $this->createMock(WikiPageStorage::class);
        $storage->expects(self::once())->method('read')->with('guide')->willReturn($fileContents);

        $result = $this->handler($articles, $blocks, $links, $storage)->__invoke(new GetWikiArticleQuery('guide'));

        self::assertSame([
            'slug' => 'guide',
            'title' => 'Disk Title',
            'content' => 'Disk body',
            'contentHash' => hash('xxh3', $fileContents),
            'createdAt' => $article->createdAt()->format(\DateTimeInterface::ATOM),
            'updatedAt' => $article->updatedAt()->format(\DateTimeInterface::ATOM),
            'backlinks' => [],
            'resolvedTargets' => [],
        ], $result);
    }

    public function testUnknownIndexArticleThrowsNotFound(): void
    {
        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->expects(self::once())->method('findBySlug')->with('guide')->willReturn(null);

        $blocks = $this->createMock(WikiBlockRepository::class);
        $links = $this->createMock(WikiLinkRepository::class);

        $storage = $this->createMock(WikiPageStorage::class);
        $storage->expects(self::never())->method('read');

        $this->expectException(WikiArticleNotFoundException::class);
        $this->handler($articles, $blocks, $links, $storage)->__invoke(new GetWikiArticleQuery('guide'));
    }

    public function testMissingFileThrowsNotFound(): void
    {
        $article = WikiArticle::create(Uuid::uuid4(), 'guide', 'Guide', hash('xxh3', 'guide'));

        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->expects(self::once())->method('findBySlug')->with('guide')->willReturn($article);

        $blocks = $this->createMock(WikiBlockRepository::class);
        $links = $this->createMock(WikiLinkRepository::class);
        $links->expects(self::never())->method('findBacklinks');

        $storage = $this->createMock(WikiPageStorage::class);
        $storage->expects(self::once())->method('read')->with('guide')->willReturn(null);

        $this->expectException(WikiArticleNotFoundException::class);
        $this->handler($articles, $blocks, $links, $storage)->__invoke(new GetWikiArticleQuery('guide'));
    }
}
