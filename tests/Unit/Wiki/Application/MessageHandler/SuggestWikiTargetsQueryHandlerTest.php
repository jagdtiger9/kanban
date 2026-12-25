<?php

declare(strict_types=1);

namespace App\Tests\Unit\Wiki\Application\MessageHandler;

use App\Wiki\Application\Message\Query\SuggestWikiTargetsQuery;
use App\Wiki\Application\MessageHandler\SuggestWikiTargetsQueryHandler;
use App\Wiki\Domain\Entity\WikiArticle;
use App\Wiki\Domain\Entity\WikiBlock;
use App\Wiki\Domain\Repository\WikiArticleRepository;
use App\Wiki\Domain\Repository\WikiBlockRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class SuggestWikiTargetsQueryHandlerTest extends TestCase
{
    public function testSuggestsArticlesWithoutSlug(): void
    {
        $articles = [];
        for ($i = 1; $i <= 12; $i++) {
            $articles[] = WikiArticle::create(
                Uuid::uuid4(),
                'page-' . $i,
                'Page ' . $i,
                hash('xxh3', 'page-' . $i),
            );
        }

        $articleRepository = $this->createMock(WikiArticleRepository::class);
        $articleRepository->expects(self::once())->method('findAll')->with('page')->willReturn($articles);

        $blockRepository = $this->createMock(WikiBlockRepository::class);
        $blockRepository->expects(self::never())->method('searchByArticle');

        $result = (new SuggestWikiTargetsQueryHandler($articleRepository, $blockRepository))
            ->__invoke(new SuggestWikiTargetsQuery('page'));

        $expected = array_map(
            static fn(WikiArticle $article): array => [
                'slug' => $article->slug(),
                'title' => $article->title(),
            ],
            array_slice($articles, 0, 10),
        );
        self::assertSame($expected, $result);
    }

    public function testSuggestsBlocksOfSlugArticle(): void
    {
        $article = WikiArticle::create(Uuid::uuid4(), 'guide', 'Guide', hash('xxh3', 'guide'));
        $blocks = [];
        for ($i = 1; $i <= 11; $i++) {
            $blocks[] = WikiBlock::create(
                Uuid::uuid4(),
                $article->id(),
                'block-' . $i,
                'Preview ' . $i,
            );
        }

        $articleRepository = $this->createMock(WikiArticleRepository::class);
        $articleRepository->expects(self::once())->method('findBySlug')->with('guide')->willReturn($article);
        $articleRepository->expects(self::never())->method('findAll');

        $blockRepository = $this->createMock(WikiBlockRepository::class);
        $blockRepository->expects(self::once())
            ->method('searchByArticle')
            ->with($article->id(), 'prev')
            ->willReturn($blocks);

        $result = (new SuggestWikiTargetsQueryHandler($articleRepository, $blockRepository))
            ->__invoke(new SuggestWikiTargetsQuery('prev', 'guide'));

        $expected = array_map(
            static fn(WikiBlock $block): array => [
                'blockId' => $block->blockId(),
                'previewText' => $block->previewText(),
            ],
            array_slice($blocks, 0, 10),
        );
        self::assertSame($expected, $result);
    }

    public function testUnknownSlugReturnsNoSuggestions(): void
    {
        $articleRepository = $this->createMock(WikiArticleRepository::class);
        $articleRepository->expects(self::once())->method('findBySlug')->with('guide')->willReturn(null);
        $articleRepository->expects(self::never())->method('findAll');

        $blockRepository = $this->createMock(WikiBlockRepository::class);
        $blockRepository->expects(self::never())->method('searchByArticle');

        $result = (new SuggestWikiTargetsQueryHandler($articleRepository, $blockRepository))
            ->__invoke(new SuggestWikiTargetsQuery('prev', 'guide'));

        self::assertSame([], $result);
    }
}
