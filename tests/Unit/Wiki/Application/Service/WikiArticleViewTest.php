<?php

declare(strict_types=1);

namespace App\Tests\Unit\Wiki\Application\Service;

use App\Wiki\Application\Service\WikiArticleView;
use App\Wiki\Domain\Entity\WikiArticle;
use App\Wiki\Domain\Entity\WikiBlock;
use App\Wiki\Domain\Repository\WikiArticleRepository;
use App\Wiki\Domain\Repository\WikiBlockRepository;
use App\Wiki\Domain\Repository\WikiLinkRepository;
use App\Wiki\Domain\ValueObject\WikiBlockData;
use App\Wiki\Domain\ValueObject\WikiDocument;
use App\Wiki\Domain\ValueObject\WikiLinkData;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class WikiArticleViewTest extends TestCase
{
    public function testBuildsPayloadWithBacklinksAndResolvedTargets(): void
    {
        $fileContents = "# Home\n\nBody\n";
        $article = WikiArticle::create(Uuid::uuid4(), 'home', 'Home', hash('xxh3', $fileContents));
        $present = WikiArticle::create(Uuid::uuid4(), 'present', 'Present', hash('xxh3', 'present'));
        $alpha = WikiArticle::create(Uuid::uuid4(), 'alpha', 'Alpha', hash('xxh3', 'alpha'));
        $beta = WikiArticle::create(Uuid::uuid4(), 'beta', 'Beta', hash('xxh3', 'beta'));

        $document = new WikiDocument(
            'Home Title',
            'Home body',
            $fileContents,
            [new WikiBlockData('intro', 'Intro preview')],
            [
                new WikiLinkData('present', null),
                new WikiLinkData('missing', null),
                new WikiLinkData('present', 'block-1'),
                new WikiLinkData('present', 'no-such-block'),
                new WikiLinkData('missing', 'block-1'),
                new WikiLinkData(null, 'intro'),
                new WikiLinkData(null, 'nope'),
                new WikiLinkData('home', 'intro'),
                new WikiLinkData('home', 'nope'),
            ],
        );

        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->expects(self::once())
            ->method('findExistingSlugs')
            ->with(['present', 'missing'])
            ->willReturn(['present']);
        $articles->expects(self::once())
            ->method('findBySlug')
            ->with('present')
            ->willReturn($present);

        $blocks = $this->createMock(WikiBlockRepository::class);
        $blocks->expects(self::once())
            ->method('findByArticleId')
            ->with($present->id())
            ->willReturn([WikiBlock::create(Uuid::uuid4(), $present->id(), 'block-1', 'Block one')]);

        $links = $this->createMock(WikiLinkRepository::class);
        $links->expects(self::once())
            ->method('findBacklinks')
            ->with('home')
            ->willReturn([$alpha, $beta]);

        $payload = (new WikiArticleView($articles, $blocks, $links))->build($article, $document);

        self::assertSame([
            'slug' => 'home',
            'title' => 'Home Title',
            'content' => 'Home body',
            'contentHash' => hash('xxh3', $fileContents),
            'createdAt' => $article->createdAt()->format(\DateTimeInterface::ATOM),
            'updatedAt' => $article->updatedAt()->format(\DateTimeInterface::ATOM),
            'backlinks' => [
                ['slug' => 'alpha', 'title' => 'Alpha'],
                ['slug' => 'beta', 'title' => 'Beta'],
            ],
            'resolvedTargets' => [
                'present' => true,
                'missing' => false,
                'present#block-1' => true,
                'present#no-such-block' => false,
                'missing#block-1' => false,
                '#intro' => true,
                '#nope' => false,
                'home#intro' => true,
                'home#nope' => false,
            ],
        ], $payload);
    }

    public function testPageWithoutLinksSkipsTargetLookups(): void
    {
        $article = WikiArticle::create(Uuid::uuid4(), 'home', 'Home', hash('xxh3', '# Home'));
        $document = new WikiDocument('Home', '', '# Home', [], []);

        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->expects(self::never())->method('findExistingSlugs');
        $articles->expects(self::never())->method('findBySlug');

        $blocks = $this->createMock(WikiBlockRepository::class);
        $blocks->expects(self::never())->method('findByArticleId');

        $links = $this->createMock(WikiLinkRepository::class);
        $links->expects(self::once())->method('findBacklinks')->with('home')->willReturn([]);

        $payload = (new WikiArticleView($articles, $blocks, $links))->build($article, $document);

        self::assertSame([], $payload['backlinks']);
        self::assertSame([], $payload['resolvedTargets']);
    }
}
