<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mcp\Infrastructure;

use App\Board\Domain\Entity\Attachment;
use App\Mcp\Infrastructure\Tool\McpFiles;
use App\Shared\Application\Media\MediaPolicy;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Content\BlobResourceContents;
use Mcp\Schema\Content\EmbeddedResource;
use Mcp\Schema\Content\ImageContent;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Content\TextResourceContents;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class McpFilesTest extends TestCase
{
    private McpFiles $files;

    protected function setUp(): void
    {
        $this->files = new McpFiles(new MediaPolicy());
    }

    protected function tearDown(): void
    {
        $this->files->cleanup();
    }

    public function testUploadIsAValidFileWithTheDecodedContents(): void
    {
        $file = $this->files->upload('notes.txt', base64_encode('hello'));

        self::assertTrue($file->isValid());
        self::assertSame('notes.txt', $file->getClientOriginalName());
        self::assertSame('hello', file_get_contents($file->getPathname()));
    }

    public function testUploadNameLosesItsPath(): void
    {
        self::assertSame('x.txt', $this->files->upload('../../etc/x.txt', base64_encode('a'))->getClientOriginalName());
    }

    public function testCleanupRemovesTheTemporaryFiles(): void
    {
        $path = $this->files->upload('a.txt', base64_encode('a'))->getPathname();

        $this->files->cleanup();

        self::assertFileDoesNotExist($path);
    }

    public function testRejectsInvalidBase64(): void
    {
        $this->expectException(ToolCallException::class);
        $this->files->upload('a.txt', 'not base64!');
    }

    public function testRejectsAnEmptyFile(): void
    {
        $this->expectException(ToolCallException::class);
        $this->files->upload('a.txt', '');
    }

    public function testRejectsAFileOverTheLimit(): void
    {
        $this->expectException(ToolCallException::class);
        $this->files->upload('big.pdf', base64_encode(str_repeat('a', McpFiles::MAX_BYTES + 1)));
    }

    public function testTextFileComesAsText(): void
    {
        $contents = $this->files->contents($this->attachment('text/markdown', 5), $this->stream('# Hi!'));

        self::assertInstanceOf(TextContent::class, $contents[0]);
        self::assertInstanceOf(EmbeddedResource::class, $contents[1]);
        self::assertInstanceOf(TextResourceContents::class, $contents[1]->resource);
        self::assertSame('# Hi!', $contents[1]->resource->text);
    }

    public function testImageComesAsImage(): void
    {
        $contents = $this->files->contents($this->attachment('image/png', 3), $this->stream('png'));

        self::assertInstanceOf(ImageContent::class, $contents[1]);
        self::assertSame(base64_encode('png'), $contents[1]->data);
        self::assertSame('image/png', $contents[1]->mimeType);
    }

    public function testOtherFileComesAsBase64(): void
    {
        $contents = $this->files->contents($this->attachment('application/pdf', 3), $this->stream('pdf'));

        self::assertInstanceOf(EmbeddedResource::class, $contents[1]);
        self::assertInstanceOf(BlobResourceContents::class, $contents[1]->resource);
        self::assertSame(base64_encode('pdf'), $contents[1]->resource->blob);
    }

    public function testFileOverTheLimitIsNotSentAndTheStreamIsClosed(): void
    {
        $stream = $this->stream('x');

        try {
            $this->files->contents($this->attachment('application/pdf', McpFiles::MAX_BYTES + 1), $stream);
            self::fail('Expected a refusal');
        } catch (ToolCallException) {
            self::assertFalse(is_resource($stream));
        }
    }

    private function attachment(string $mimeType, int $size): Attachment
    {
        return Attachment::create(Uuid::uuid4(), Uuid::uuid4(), null, Uuid::uuid4(), 'file', 'key', null, $mimeType, $size);
    }

    /**
     * @return resource
     */
    private function stream(string $contents)
    {
        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, $contents);
        rewind($stream);

        return $stream;
    }
}
