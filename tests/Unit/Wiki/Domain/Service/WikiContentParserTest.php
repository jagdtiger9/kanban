<?php

declare(strict_types=1);

namespace App\Tests\Unit\Wiki\Domain\Service;

use App\Wiki\Domain\Exception\InvalidWikiContentException;
use App\Wiki\Domain\Service\WikiContentParser;
use App\Wiki\Domain\ValueObject\WikiBlockData;
use App\Wiki\Domain\ValueObject\WikiLinkData;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WikiContentParserTest extends TestCase
{
    private WikiContentParser $parser;

    protected function setUp(): void
    {
        $this->parser = new WikiContentParser();
    }

    public function testSerializesTitleAndBodyIntoCanonicalFile(): void
    {
        $document = $this->parser->parse('  My page  ', "Hello\n\nWorld\n\n");

        self::assertSame('My page', $document->title());
        self::assertSame("Hello\n\nWorld", $document->content());
        self::assertSame("# My page\n\nHello\n\nWorld\n", $document->fileContents());
        self::assertSame(hash('xxh3', "# My page\n\nHello\n\nWorld\n"), $document->contentHash());
        self::assertSame([], $document->blocks());
        self::assertSame([], $document->links());
    }

    public function testEmptyBodyIsSerializedWithoutExtraBlankLines(): void
    {
        $document = $this->parser->parse('Empty', "  \n\n");

        self::assertSame('', $document->content());
        self::assertSame("# Empty\n", $document->fileContents());
    }

    public function testNormalizesLineEndingsBeforeIndexing(): void
    {
        $document = $this->parser->parse('T', "Line one\r\nLine two ^crlf-id\r\n");

        self::assertSame("Line one\nLine two ^crlf-id", $document->content());
        self::assertEquals([new WikiBlockData('crlf-id', 'Line one Line two')], $document->blocks());
    }

    #[DataProvider('invalidTitles')]
    public function testRejectsInvalidTitle(string $title): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->parser->parse($title, 'Body');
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

    public function testAcceptsMaxLengthTitle(): void
    {
        $title = str_repeat('a', 200);

        self::assertSame($title, $this->parser->parse($title, 'Body')->title());
    }

    public function testParseFileRoundTripsCanonicalDocument(): void
    {
        $body = "Intro paragraph ^intro\n\n- list item ^item\n\nSee [[other]] and [[other#^missing|Alias]].";
        $original = $this->parser->parse('My page', $body);

        $parsed = $this->parser->parseFile('my-page', $original->fileContents());

        self::assertSame($original->title(), $parsed->title());
        self::assertSame($original->content(), $parsed->content());
        self::assertSame($original->contentHash(), $parsed->contentHash());
        self::assertEquals($original->blocks(), $parsed->blocks());
        self::assertEquals($original->links(), $parsed->links());
    }

    public function testParseFileWithoutHeadingFallsBackToHumanizedSlug(): void
    {
        $raw = "Just body\n";

        $document = $this->parser->parseFile('quick-start', $raw);

        self::assertSame('Quick start', $document->title());
        self::assertSame('Just body', $document->content());
        self::assertSame($raw, $document->fileContents());
        self::assertSame(hash('xxh3', $raw), $document->contentHash());
    }

    public function testParseFileHashesRawBytesWhenFileIsNotCanonical(): void
    {
        $raw = "# Title\r\n\r\nBody\r\n";

        $document = $this->parser->parseFile('stale-slug', $raw);

        self::assertSame('Title', $document->title());
        self::assertSame('Body', $document->content());
        self::assertSame($raw, $document->fileContents());
        self::assertSame(hash('xxh3', $raw), $document->contentHash());
    }

    public function testParseFileWithBlankHeadingFallsBackToSlugTitle(): void
    {
        $raw = "# \nBody";

        $document = $this->parser->parseFile('my-page', $raw);

        self::assertSame('My page', $document->title());
        self::assertSame($raw, $document->content());
    }

    public function testExtractsParagraphBlock(): void
    {
        $document = $this->parser->parse('T', "First paragraph ^para-1\n\nSecond paragraph");

        self::assertEquals([new WikiBlockData('para-1', 'First paragraph')], $document->blocks());
    }

    public function testExtractsBlockIdOnTrailingLineOfParagraph(): void
    {
        $document = $this->parser->parse('T', "First line\nsecond line\n^multi-line");

        self::assertEquals([new WikiBlockData('multi-line', 'First line second line')], $document->blocks());
    }

    public function testExtractsListAndBlockquoteBlocks(): void
    {
        $content = "- First item ^item-one\n- Second item\n  continued ^item-two\n\n> Quoted line\n> second line ^quote-one";

        $document = $this->parser->parse('T', $content);

        self::assertEquals(
            [
                new WikiBlockData('item-one', 'First item'),
                new WikiBlockData('item-two', 'Second item continued'),
                new WikiBlockData('quote-one', 'Quoted line second line'),
            ],
            $document->blocks(),
        );
    }

    public function testExtractsBlockWithEmptyPreview(): void
    {
        $document = $this->parser->parse('T', '^alone-id');

        self::assertEquals([new WikiBlockData('alone-id', '')], $document->blocks());
    }

    public function testBlockIdMustBeTrailingAndValid(): void
    {
        $content = "Text^not-atom\n\nText ^ab\n\nText ^a_b\n\nMiddle ^mid-id text\n\nValid ^end-id";

        $document = $this->parser->parse('T', $content);

        self::assertEquals([new WikiBlockData('end-id', 'Valid')], $document->blocks());
    }

    public function testAcceptsUppercaseAndMaxLengthBlockId(): void
    {
        $blockId = str_repeat('A', 32);

        $document = $this->parser->parse('T', "Text ^$blockId");

        self::assertEquals([new WikiBlockData($blockId, 'Text')], $document->blocks());
    }

    public function testIgnoresBlockIdsInsideInlineCode(): void
    {
        $content = "Text `^inline-one`\n\n`^inline-two`\n\nText ^inline-three `code`\n\nText `code` ^inline-four";

        $document = $this->parser->parse('T', $content);

        self::assertEquals([new WikiBlockData('inline-four', 'Text `code`')], $document->blocks());
    }

    public function testIgnoresBlockIdsInsideFencedCode(): void
    {
        $content = "```php\n^fenced-id\n```\n\n~~~\n^tilde-id\n~~~\n\nReal ^real-id";

        $document = $this->parser->parse('T', $content);

        self::assertEquals([new WikiBlockData('real-id', 'Real')], $document->blocks());
    }

    public function testDuplicateBlockIdsThrow(): void
    {
        $this->expectException(InvalidWikiContentException::class);
        $this->expectExceptionMessage('same-id');

        $this->parser->parse('T', "First ^same-id\n\n- Second ^same-id");
    }

    public function testPreviewCollapsesWhitespace(): void
    {
        $document = $this->parser->parse('T', "Line   one\nline\ttwo ^ws-block");

        self::assertEquals([new WikiBlockData('ws-block', 'Line one line two')], $document->blocks());
    }

    public function testPreviewTruncatesAtMaxLengthWithEllipsis(): void
    {
        $text = trim(str_repeat('word ', 30));

        $document = $this->parser->parse('T', $text . ' ^long-block');

        $preview = $document->blocks()[0]->previewText;
        self::assertSame(120, mb_strlen($preview, 'UTF-8'));
        self::assertStringStartsWith('word word', $preview);
        self::assertStringEndsWith('…', $preview);
    }

    public function testPreviewKeepsExactlyMaxLengthWithoutEllipsis(): void
    {
        $document = $this->parser->parse('T', str_repeat('a', 120) . ' ^exact-block');

        self::assertSame(str_repeat('a', 120), $document->blocks()[0]->previewText);
    }

    public function testPreviewTruncatesOneOverMaxLength(): void
    {
        $document = $this->parser->parse('T', str_repeat('a', 121) . ' ^over-block');

        self::assertSame(str_repeat('a', 119) . '…', $document->blocks()[0]->previewText);
    }

    public function testExtractsAllLinkForms(): void
    {
        $content = implode("\n\n", [
            '[[alpha]]',
            '[[beta|Beta Page]]',
            '[[gamma#^gamma-block]]',
            '[[delta#^delta-block|Delta page]]',
            '[[#^same-block]]',
            '[[#^other-block|Alias]]',
        ]);

        $document = $this->parser->parse('T', $content);

        self::assertEquals(
            [
                new WikiLinkData('alpha', null),
                new WikiLinkData('beta', null),
                new WikiLinkData('gamma', 'gamma-block'),
                new WikiLinkData('delta', 'delta-block'),
                new WikiLinkData(null, 'same-block'),
                new WikiLinkData(null, 'other-block'),
            ],
            $document->links(),
        );
    }

    public function testTrimsWhitespaceAroundLinkTarget(): void
    {
        $document = $this->parser->parse('T', '[[ alpha |Alias]] [[ beta#^block-id ]] [[#^block-id|Alias]]');

        self::assertEquals(
            [
                new WikiLinkData('alpha', null),
                new WikiLinkData('beta', 'block-id'),
                new WikiLinkData(null, 'block-id'),
            ],
            $document->links(),
        );
    }

    public function testIgnoresLinksInsideCode(): void
    {
        $content = "`[[inline-link]]`\n\n``[[double-backtick]]``\n\n```\n[[fenced-link]]\n```\n\n~~~\n[[tilde-link]]\n~~~\n\n[[real-link]]";

        $document = $this->parser->parse('T', $content);

        self::assertEquals([new WikiLinkData('real-link', null)], $document->links());
    }

    public function testLeavesUnparseableBracketsLiteral(): void
    {
        $content = '[[Upper]] [[two words]] [[slug#section]] [[slug#^ab]] [[#^ab]] [[]] [[|alias]] [[slug#^valid-block]] [[valid-slug|ok]]';

        $document = $this->parser->parse('T', $content);

        self::assertEquals(
            [
                new WikiLinkData('slug', 'valid-block'),
                new WikiLinkData('valid-slug', null),
            ],
            $document->links(),
        );
    }

    public function testDeduplicatesLinksPerTarget(): void
    {
        $content = '[[alpha]] [[alpha|Again]] [[alpha#^blk-one]] [[alpha#^blk-one|Twice]] [[#^same-block]] [[#^same-block|Alias]]';

        $document = $this->parser->parse('T', $content);

        self::assertEquals(
            [
                new WikiLinkData('alpha', null),
                new WikiLinkData('alpha', 'blk-one'),
                new WikiLinkData(null, 'same-block'),
            ],
            $document->links(),
        );
    }

    public function testExtractsLinksFromListItemsAndBlockquotes(): void
    {
        $content = "- [[list-target]]\n\n> [[quote-target]]";

        $document = $this->parser->parse('T', $content);

        self::assertEquals(
            [
                new WikiLinkData('list-target', null),
                new WikiLinkData('quote-target', null),
            ],
            $document->links(),
        );
    }

    public function testIgnoresSlugsLongerThanMaxLength(): void
    {
        $slug100 = str_repeat('a', 100);
        $slug101 = str_repeat('a', 101);

        $document = $this->parser->parse('T', "[[$slug100]] [[$slug101]]");

        self::assertEquals([new WikiLinkData($slug100, null)], $document->links());
    }

    public function testAcceptsMaxLengthBlockIdInLink(): void
    {
        $blockId = str_repeat('a', 32);

        $document = $this->parser->parse('T', "[[slug#^$blockId]] [[slug#^ab]] [[slug#^" . str_repeat('a', 33) . ']]');

        self::assertEquals([new WikiLinkData('slug', $blockId)], $document->links());
    }
}
