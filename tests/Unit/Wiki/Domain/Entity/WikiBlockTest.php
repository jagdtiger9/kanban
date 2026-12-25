<?php

declare(strict_types=1);

namespace App\Tests\Unit\Wiki\Domain\Entity;

use App\Wiki\Domain\Entity\WikiBlock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class WikiBlockTest extends TestCase
{
    public function testCreateSetsFields(): void
    {
        $id = Uuid::uuid4();
        $articleId = Uuid::uuid4();

        $block = WikiBlock::create($id, $articleId, 'block-id', 'Some preview');

        self::assertSame($id, $block->id());
        self::assertSame($articleId, $block->articleId());
        self::assertSame('block-id', $block->blockId());
        self::assertSame('Some preview', $block->previewText());
    }

    public function testCreateAcceptsEmptyPreview(): void
    {
        $block = WikiBlock::create(Uuid::uuid4(), Uuid::uuid4(), 'block-id', '');

        self::assertSame('', $block->previewText());
    }

    public function testCreateAcceptsMaxLengthMultibytePreview(): void
    {
        $preview = str_repeat('é', 120);

        $block = WikiBlock::create(Uuid::uuid4(), Uuid::uuid4(), 'block-id', $preview);

        self::assertSame($preview, $block->previewText());
    }

    public function testCreateRejectsPreviewOverMaxLength(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        WikiBlock::create(Uuid::uuid4(), Uuid::uuid4(), 'block-id', str_repeat('é', 121));
    }

    #[DataProvider('invalidBlockIds')]
    public function testCreateRejectsInvalidBlockId(string $blockId): void
    {
        $this->expectException(\InvalidArgumentException::class);

        WikiBlock::create(Uuid::uuid4(), Uuid::uuid4(), $blockId, 'Preview');
    }

    /** @return iterable<string, array{string}> */
    public static function invalidBlockIds(): iterable
    {
        yield 'empty' => [''];
        yield 'too short' => ['ab'];
        yield 'too long' => [str_repeat('a', 33)];
        yield 'underscore' => ['has_underscore'];
        yield 'space' => ['has space'];
    }

    public function testCreateAcceptsBoundaryBlockIds(): void
    {
        $shortest = WikiBlock::create(Uuid::uuid4(), Uuid::uuid4(), 'a-b', 'Preview');
        $longestId = str_repeat('a', 32);
        $longest = WikiBlock::create(Uuid::uuid4(), Uuid::uuid4(), $longestId, 'Preview');

        self::assertSame('a-b', $shortest->blockId());
        self::assertSame($longestId, $longest->blockId());
    }
}
