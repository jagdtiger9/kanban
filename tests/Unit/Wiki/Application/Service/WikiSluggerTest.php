<?php

declare(strict_types=1);

namespace App\Tests\Unit\Wiki\Application\Service;

use App\Wiki\Application\Service\WikiSlugger;
use App\Wiki\Domain\Repository\WikiArticleRepository;
use App\Wiki\Domain\WikiSyntax;
use PHPUnit\Framework\TestCase;

final class WikiSluggerTest extends TestCase
{
    /** @param list<string> $existing */
    private function slugger(array $existing): WikiSlugger
    {
        $repository = $this->createMock(WikiArticleRepository::class);
        $repository->method('existsBySlug')->willReturnCallback(
            static fn(string $slug): bool => in_array($slug, $existing, true),
        );

        return new WikiSlugger($repository);
    }

    public function testKebabCasesAndLowercasesTitle(): void
    {
        self::assertSame('cafe-au-lait', $this->slugger([])->slugForTitle('Café au Lait!'));
    }

    public function testFallsBackToArticleWhenTitleHasNoSlugCharacters(): void
    {
        self::assertSame('article', $this->slugger([])->slugForTitle('!!!'));
    }

    public function testEmptyTitleFallsBackToArticle(): void
    {
        self::assertSame('article', $this->slugger([])->slugForTitle(''));
    }

    public function testAppendsSuffixesUntilSlugIsFree(): void
    {
        self::assertSame(
            'hello-world-3',
            $this->slugger(['hello-world', 'hello-world-2'])->slugForTitle('Hello World'),
        );
    }

    public function testFallbackSlugAlsoGetsSuffixWhenTaken(): void
    {
        self::assertSame('article-2', $this->slugger(['article'])->slugForTitle(''));
    }

    public function testSuffixedSlugStaysWithinMaxLength(): void
    {
        $base = str_repeat('a', 100);
        $result = $this->slugger([$base])->slugForTitle(str_repeat('a', 150));

        self::assertSame(str_repeat('a', 98) . '-2', $result);
        self::assertSame(WikiSyntax::SLUG_MAX_LENGTH, strlen($result));
        self::assertMatchesRegularExpression(WikiSyntax::SLUG_PATTERN, $result);
    }
}
