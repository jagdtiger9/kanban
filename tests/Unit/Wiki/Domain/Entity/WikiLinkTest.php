<?php

declare(strict_types=1);

namespace App\Tests\Unit\Wiki\Domain\Entity;

use App\Wiki\Domain\Entity\WikiLink;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class WikiLinkTest extends TestCase
{
    public function testCreateWithSlugOnly(): void
    {
        $id = Uuid::uuid4();
        $articleId = Uuid::uuid4();

        $link = WikiLink::create($id, $articleId, 'my-page', null);

        self::assertSame($id, $link->id());
        self::assertSame($articleId, $link->articleId());
        self::assertSame('my-page', $link->targetSlug());
        self::assertNull($link->targetBlockId());
        self::assertSame('my-page', $link->targetKey());
    }

    public function testCreateWithBlockOnlyIsSamePageLink(): void
    {
        $link = WikiLink::create(Uuid::uuid4(), Uuid::uuid4(), null, 'block-id');

        self::assertNull($link->targetSlug());
        self::assertSame('block-id', $link->targetBlockId());
        self::assertSame('#block-id', $link->targetKey());
    }

    public function testCreateWithSlugAndBlock(): void
    {
        $link = WikiLink::create(Uuid::uuid4(), Uuid::uuid4(), 'my-page', 'block-id');

        self::assertSame('my-page', $link->targetSlug());
        self::assertSame('block-id', $link->targetBlockId());
        self::assertSame('my-page#block-id', $link->targetKey());
    }

    public function testCreateRejectsLinkWithoutTarget(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        WikiLink::create(Uuid::uuid4(), Uuid::uuid4(), null, null);
    }

    #[DataProvider('invalidSlugs')]
    public function testCreateRejectsInvalidTargetSlug(string $slug): void
    {
        $this->expectException(\InvalidArgumentException::class);

        WikiLink::create(Uuid::uuid4(), Uuid::uuid4(), $slug, null);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidSlugs(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['My-Page'];
        yield 'underscore' => ['my_page'];
        yield 'too long' => [str_repeat('a', 101)];
    }

    #[DataProvider('invalidBlockIds')]
    public function testCreateRejectsInvalidTargetBlockId(string $blockId): void
    {
        $this->expectException(\InvalidArgumentException::class);

        WikiLink::create(Uuid::uuid4(), Uuid::uuid4(), null, $blockId);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidBlockIds(): iterable
    {
        yield 'empty' => [''];
        yield 'too short' => ['ab'];
        yield 'too long' => [str_repeat('a', 33)];
        yield 'underscore' => ['bad_id'];
    }
}
