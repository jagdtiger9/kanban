<?php

declare(strict_types=1);

namespace App\Tests\Unit\Wiki\Application\MessageHandler;

use App\Wiki\Application\Message\Query\ListWikiArticlesQuery;
use App\Wiki\Application\MessageHandler\ListWikiArticlesQueryHandler;
use App\Wiki\Domain\Entity\WikiArticle;
use App\Wiki\Domain\Repository\WikiArticleRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class ListWikiArticlesQueryHandlerTest extends TestCase
{
    public function testPassesQueryToRepositoryAndMapsSummaries(): void
    {
        $first = WikiArticle::create(Uuid::uuid4(), 'alpha', 'Alpha', hash('xxh3', 'alpha'));
        $second = WikiArticle::create(Uuid::uuid4(), 'beta', 'Beta', hash('xxh3', 'beta'));

        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->expects(self::once())->method('findAll')->with('term')->willReturn([$first, $second]);

        $result = (new ListWikiArticlesQueryHandler($articles))->__invoke(new ListWikiArticlesQuery('term'));

        self::assertSame([
            [
                'slug' => 'alpha',
                'title' => 'Alpha',
                'updatedAt' => $first->updatedAt()->format(\DateTimeInterface::ATOM),
            ],
            [
                'slug' => 'beta',
                'title' => 'Beta',
                'updatedAt' => $second->updatedAt()->format(\DateTimeInterface::ATOM),
            ],
        ], $result);
    }

    public function testDefaultsToEmptyQuery(): void
    {
        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->expects(self::once())->method('findAll')->with('')->willReturn([]);

        self::assertSame([], (new ListWikiArticlesQueryHandler($articles))->__invoke(new ListWikiArticlesQuery()));
    }
}
