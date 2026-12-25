<?php

declare(strict_types=1);

namespace App\Tests\Unit\Wiki\Application\MessageHandler;

use App\Wiki\Application\Message\Query\SlugifyWikiTitleQuery;
use App\Wiki\Application\MessageHandler\SlugifyWikiTitleQueryHandler;
use App\Wiki\Application\Service\WikiSlugger;
use App\Wiki\Domain\Repository\WikiArticleRepository;
use PHPUnit\Framework\TestCase;

final class SlugifyWikiTitleQueryHandlerTest extends TestCase
{
    public function testReturnsAvailableSlugForTitle(): void
    {
        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->method('existsBySlug')->willReturnCallback(
            static fn(string $slug): bool => $slug === 'my-page',
        );

        $result = (new SlugifyWikiTitleQueryHandler(new WikiSlugger($articles)))
            ->__invoke(new SlugifyWikiTitleQuery('My Page'));

        self::assertSame(['slug' => 'my-page-2'], $result);
    }
}
