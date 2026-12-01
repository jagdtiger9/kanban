<?php

declare(strict_types=1);

namespace App\Mcp\Infrastructure\Tool;

use App\Board\Domain\Entity\Attachment;
use App\Shared\Application\Media\MediaPolicy;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Content\BlobResourceContents;
use Mcp\Schema\Content\Content;
use Mcp\Schema\Content\EmbeddedResource;
use Mcp\Schema\Content\ImageContent;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Content\TextResourceContents;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Files cross MCP as base64 inside the JSON request and answer, so they are capped well
 * below the core limits. Uploads are handed to the same Board commands as the site:
 * the core still checks type, size and per-card limits.
 */
final class McpFiles
{
    public const int MAX_BYTES = 10 * 1024 * 1024;

    /** @var list<string> */
    private array $temporaryPaths = [];

    public function __construct(private MediaPolicy $policy)
    {
    }

    /**
     * A file the agent sent, as an upload the Board commands accept. The `test` flag
     * marks it as not coming from an HTTP form, otherwise isValid() rejects it.
     * Call cleanup() when the command is done.
     */
    public function upload(string $name, string $contentBase64): UploadedFile
    {
        $name = trim(basename(str_replace('\\', '/', $name)));
        if ($name === '' || mb_strlen($name) > 255) {
            throw new ToolCallException('File name must be 1–255 characters.');
        }

        // a rough size check before decoding: base64 is 4 characters per 3 bytes
        if (strlen($contentBase64) > intdiv(self::MAX_BYTES, 3) * 4 + 4) {
            throw new ToolCallException($this->tooLarge($name));
        }
        $bytes = base64_decode($contentBase64, true);
        if ($bytes === false) {
            throw new ToolCallException(sprintf('File "%s": contentBase64 is not valid base64.', $name));
        }
        if ($bytes === '') {
            throw new ToolCallException(sprintf('File "%s" is empty.', $name));
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new ToolCallException($this->tooLarge($name));
        }

        $path = tempnam(sys_get_temp_dir(), 'mcp-upload-');
        if ($path === false || file_put_contents($path, $bytes) === false) {
            throw new \RuntimeException('Cannot write a temporary file for an MCP upload');
        }
        $this->temporaryPaths[] = $path;

        // the type is detected from the contents by the core, not taken from the agent
        return new UploadedFile($path, $name, null, null, true);
    }

    public function cleanup(): void
    {
        foreach ($this->temporaryPaths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        $this->temporaryPaths = [];
    }

    /**
     * The file for the agent: a short description, then the contents.
     *
     * @param resource $stream
     *
     * @return list<Content>
     */
    public function contents(Attachment $attachment, $stream): array
    {
        try {
            if ($attachment->sizeBytes() > self::MAX_BYTES) {
                throw new ToolCallException(sprintf(
                    'File "%s" is %d MB; MCP sends files up to %d MB. Open the card on the site to download it.',
                    $attachment->originalName(),
                    (int)ceil($attachment->sizeBytes() / 1024 / 1024),
                    intdiv(self::MAX_BYTES, 1024 * 1024),
                ));
            }
            $bytes = stream_get_contents($stream, self::MAX_BYTES + 1);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
        if ($bytes === false) {
            throw new \RuntimeException('Cannot read the attachment');
        }

        $mimeType = $attachment->mimeType();
        $uri = 'kanban://attachments/' . $attachment->id()->toString();
        $about = new TextContent(json_encode(
            ['file' => McpPresenter::attachment($attachment)],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ));

        // text that is not valid UTF-8 cannot travel as JSON text: send it as base64
        if ($this->policy->isText($mimeType) && mb_check_encoding($bytes, 'UTF-8')) {
            return [$about, new EmbeddedResource(new TextResourceContents($uri, $mimeType, $bytes))];
        }
        if ($this->policy->isImage($mimeType)) {
            return [$about, new ImageContent(base64_encode($bytes), $mimeType)];
        }

        return [$about, new EmbeddedResource(new BlobResourceContents($uri, $mimeType, base64_encode($bytes)))];
    }

    private function tooLarge(string $name): string
    {
        return sprintf('File "%s" is larger than %d MB, the MCP limit.', $name, intdiv(self::MAX_BYTES, 1024 * 1024));
    }
}
