<?php

declare(strict_types=1);

namespace App\Tests\Unit\Wiki\Domain\Entity;

use App\Wiki\Domain\Entity\WikiArticle;
use App\Wiki\Domain\Exception\WikiEditConflictException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class WikiArticleTest extends TestCase
{
    private const string SLUG = 'my-page';
    private const string HASH = '0123456789abcdef';

    public function testCreateSetsFieldsAndTimestamps(): void
    {
        $id = Uuid::uuid4();

        $article = WikiArticle::create($id, self::SLUG, '  My page  ', self::HASH);

        self::assertSame($id, $article->id());
        self::assertSame(self::SLUG, $article->slug());
        self::assertSame('My page', $article->title());
        self::assertSame(self::HASH, $article->contentHash());
        self::assertEquals($article->createdAt(), $article->updatedAt());
    }

    public function testCreateAcceptsEmptyExpectedHash(): void
    {
        $article = WikiArticle::create(Uuid::uuid4(), self::SLUG, 'Title', self::HASH, '');

        self::assertSame(self::HASH, $article->contentHash());
    }

    public function testCreateRejectsNonEmptyExpectedHash(): void
    {
        $this->expectException(WikiEditConflictException::class);

        WikiArticle::create(Uuid::uuid4(), self::SLUG, 'Title', self::HASH, self::HASH);
    }

    public function testCreateAcceptsMaxLengthTitle(): void
    {
        $title = str_repeat('a', 200);

        self::assertSame($title, WikiArticle::create(Uuid::uuid4(), self::SLUG, $title, self::HASH)->title());
    }

    #[DataProvider('invalidSlugs')]
    public function testCreateRejectsInvalidSlug(string $slug): void
    {
        $this->expectException(\InvalidArgumentException::class);

        WikiArticle::create(Uuid::uuid4(), $slug, 'Title', self::HASH);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidSlugs(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['My-Page'];
        yield 'underscore' => ['my_page'];
        yield 'leading hyphen' => ['-page'];
        yield 'trailing hyphen' => ['page-'];
        yield 'double hyphen' => ['page--two'];
        yield 'space' => ['page name'];
        yield 'too long' => [str_repeat('a', 101)];
    }

    #[DataProvider('invalidTitles')]
    public function testCreateRejectsInvalidTitle(string $title): void
    {
        $this->expectException(\InvalidArgumentException::class);

        WikiArticle::create(Uuid::uuid4(), self::SLUG, $title, self::HASH);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidTitles(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'newline' => ["Line\nbreak"];
        yield 'carriage return' => ["Line\rbreak"];
        yield 'too long' => [str_repeat('a', 201)];
    }

    #[DataProvider('invalidHashes')]
    public function testCreateRejectsInvalidContentHash(string $hash): void
    {
        $this->expectException(\InvalidArgumentException::class);

        WikiArticle::create(Uuid::uuid4(), self::SLUG, 'Title', $hash);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidHashes(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['0123456789ABCDEF'];
        yield 'short' => ['0123456789abcde'];
        yield 'long' => ['0123456789abcdef0'];
        yield 'non-hex' => ['0123456789abcdeg'];
    }

    public function testReviseUpdatesTitleAndHash(): void
    {
        $article = WikiArticle::create(Uuid::uuid4(), self::SLUG, 'Old title', self::HASH);
        $createdAt = $article->createdAt();
        $previousUpdatedAt = $article->updatedAt();

        $article->revise(self::HASH, '  New title  ', 'fedcba9876543210');

        self::assertSame('New title', $article->title());
        self::assertSame('fedcba9876543210', $article->contentHash());
        self::assertSame($createdAt, $article->createdAt());
        self::assertGreaterThanOrEqual($previousUpdatedAt, $article->updatedAt());
    }

    public function testReviseWithIdenticalValuesKeepsUpdatedAt(): void
    {
        $article = WikiArticle::create(Uuid::uuid4(), self::SLUG, 'Title', self::HASH);
        $updatedAt = $article->updatedAt();

        $article->revise(self::HASH, 'Title', self::HASH);

        self::assertSame($updatedAt, $article->updatedAt());
    }

    #[DataProvider('staleExpectedHashes')]
    public function testReviseRejectsStaleExpectedHash(?string $expectedHash): void
    {
        $article = WikiArticle::create(Uuid::uuid4(), self::SLUG, 'Title', self::HASH);

        $this->expectException(WikiEditConflictException::class);

        $article->revise($expectedHash, 'New title', 'fedcba9876543210');
    }

    /** @return iterable<string, array{?string}> */
    public static function staleExpectedHashes(): iterable
    {
        yield 'different hash' => ['fedcba9876543210'];
        yield 'null' => [null];
        yield 'empty' => [''];
    }

    public function testStaleReviseLeavesArticleUnchanged(): void
    {
        $article = WikiArticle::create(Uuid::uuid4(), self::SLUG, 'Title', self::HASH);

        try {
            $article->revise('fedcba9876543210', 'Changed', 'fedcba9876543210');
            self::fail('Expected a conflict exception');
        } catch (WikiEditConflictException) {
        }

        self::assertSame('Title', $article->title());
        self::assertSame(self::HASH, $article->contentHash());
    }

    public function testReviseRejectsInvalidTitle(): void
    {
        $article = WikiArticle::create(Uuid::uuid4(), self::SLUG, 'Title', self::HASH);

        $this->expectException(\InvalidArgumentException::class);

        $article->revise(self::HASH, "Bad\ntitle", 'fedcba9876543210');
    }

    public function testReviseRejectsInvalidHash(): void
    {
        $article = WikiArticle::create(Uuid::uuid4(), self::SLUG, 'Title', self::HASH);

        $this->expectException(\InvalidArgumentException::class);

        $article->revise(self::HASH, 'Title', 'not-a-hash');
    }
}
