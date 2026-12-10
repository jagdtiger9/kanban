<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\Media;

use App\Shared\Application\Media\MediaPolicy;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MediaPolicyTest extends TestCase
{
    private MediaPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new MediaPolicy();
    }

    #[DataProvider('allowedTypes')]
    public function testAcceptsAllowedTypes(string $mimeType, string $extension): void
    {
        self::assertTrue($this->policy->accepts($mimeType));
        self::assertSame($extension, $this->policy->extensionFor($mimeType));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function allowedTypes(): iterable
    {
        yield 'jpeg' => ['image/jpeg', 'jpg'];
        yield 'png' => ['image/png', 'png'];
        yield 'webp' => ['image/webp', 'webp'];
        yield 'gif' => ['image/gif', 'gif'];
        yield 'pdf' => ['application/pdf', 'pdf'];
        yield 'plain text' => ['text/plain', 'txt'];
        yield 'csv' => ['text/csv', 'csv'];
        yield 'markdown' => ['text/markdown', 'md'];
        yield 'json' => ['application/json', 'json'];
        yield 'svg' => ['image/svg+xml', 'svg'];
        yield 'psd' => ['image/vnd.adobe.photoshop', 'psd'];
        yield 'ico' => ['image/vnd.microsoft.icon', 'ico'];
        yield 'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'docx'];
        yield 'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'xlsx'];
        yield 'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'pptx'];
        yield 'rtf' => ['text/rtf', 'rtf'];
        yield 'odt' => ['application/vnd.oasis.opendocument.text', 'odt'];
        yield 'ods' => ['application/vnd.oasis.opendocument.spreadsheet', 'ods'];
        yield 'odp' => ['application/vnd.oasis.opendocument.presentation', 'odp'];
        yield 'mp3' => ['audio/mpeg', 'mp3'];
        yield 'wav' => ['audio/x-wav', 'wav'];
        yield 'wav alias' => ['audio/wav', 'wav'];
        yield 'ogg' => ['audio/ogg', 'ogg'];
        yield 'ogg alias' => ['application/ogg', 'ogg'];
        yield 'aac' => ['audio/x-hx-aac-adts', 'aac'];
        yield 'aac alias' => ['audio/aac', 'aac'];
        yield 'flac' => ['audio/flac', 'flac'];
        yield 'flac alias' => ['audio/x-flac', 'flac'];
        yield 'mp4' => ['video/mp4', 'mp4'];
        yield 'avi' => ['video/x-msvideo', 'avi'];
        yield 'mkv' => ['video/x-matroska', 'mkv'];
        yield 'mov' => ['video/quicktime', 'mov'];
        yield 'wmv' => ['video/x-ms-asf', 'wmv'];
        yield 'wmv alias' => ['video/x-ms-wmv', 'wmv'];
        yield 'webm' => ['video/webm', 'webm'];
        yield 'zip' => ['application/zip', 'zip'];
        yield '7z' => ['application/x-7z-compressed', '7z'];
        yield 'tar' => ['application/x-tar', 'tar'];
        yield 'gz' => ['application/gzip', 'gz'];
        yield 'gz alias' => ['application/x-gzip', 'gz'];
    }

    #[DataProvider('rejectedTypes')]
    public function testRejectsOtherTypes(string $mimeType): void
    {
        self::assertFalse($this->policy->accepts($mimeType));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rejectedTypes(): iterable
    {
        yield 'html' => ['text/html'];
        yield 'xml' => ['application/xml'];
        yield 'javascript' => ['text/javascript'];
        yield 'php' => ['text/x-php'];
        yield 'legacy ole office' => ['application/x-ole-storage'];
        yield 'legacy cdfv2' => ['application/CDFV2'];
        yield 'legacy msword' => ['application/msword'];
        yield 'binary' => ['application/octet-stream'];
        yield 'empty' => [''];
    }

    public function testExtensionForRejectedTypeThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->policy->extensionFor('text/html');
    }

    #[DataProvider('imageTypes')]
    public function testRecognizesImages(string $mimeType, bool $isImage): void
    {
        self::assertSame($isImage, $this->policy->isImage($mimeType));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function imageTypes(): iterable
    {
        yield 'jpeg' => ['image/jpeg', true];
        yield 'png' => ['image/png', true];
        yield 'webp' => ['image/webp', true];
        yield 'gif' => ['image/gif', true];
        yield 'pdf' => ['application/pdf', false];
        yield 'text' => ['text/plain', false];
        yield 'json' => ['application/json', false];
        yield 'svg' => ['image/svg+xml', false];
        yield 'psd' => ['image/vnd.adobe.photoshop', false];
        yield 'ico' => ['image/vnd.microsoft.icon', false];
        yield 'audio' => ['audio/mpeg', false];
        yield 'video' => ['video/mp4', false];
    }

    #[DataProvider('mediaTypes')]
    public function testRecognizesMediaTypes(string $mimeType, bool $isMedia): void
    {
        self::assertSame($isMedia, $this->policy->isMedia($mimeType));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function mediaTypes(): iterable
    {
        yield 'mp3' => ['audio/mpeg', true];
        yield 'mp4' => ['video/mp4', true];
        yield 'psd' => ['image/vnd.adobe.photoshop', true];
        yield 'svg' => ['image/svg+xml', false];
        yield 'png' => ['image/png', false];
        yield 'pdf' => ['application/pdf', false];
    }

    #[DataProvider('textTypes')]
    public function testRecognizesTextTypes(string $mimeType, bool $isText): void
    {
        self::assertSame($isText, $this->policy->isText($mimeType));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function textTypes(): iterable
    {
        yield 'plain text' => ['text/plain', true];
        yield 'csv' => ['text/csv', true];
        yield 'markdown' => ['text/markdown', true];
        yield 'json' => ['application/json', true];
        yield 'pdf' => ['application/pdf', false];
        yield 'image' => ['image/png', false];
        yield 'rtf' => ['text/rtf', false];
        yield 'unknown' => ['application/zip', false];
    }

    public function testImageAndDocumentSizeLimits(): void
    {
        self::assertSame(10 * 1024 * 1024, $this->policy->maxBytes('image/png'));
        self::assertSame(25 * 1024 * 1024, $this->policy->maxBytes('application/pdf'));
        self::assertSame(25 * 1024 * 1024, $this->policy->maxBytes('text/plain'));
        self::assertSame(25 * 1024 * 1024, $this->policy->maxBytes('image/svg+xml'));
        self::assertSame(25 * 1024 * 1024, $this->policy->maxBytes('application/zip'));
        self::assertSame(100 * 1024 * 1024, $this->policy->maxBytes('audio/mpeg'));
        self::assertSame(100 * 1024 * 1024, $this->policy->maxBytes('video/mp4'));
        self::assertSame(100 * 1024 * 1024, $this->policy->maxBytes('image/vnd.adobe.photoshop'));
    }

    #[DataProvider('dimensions')]
    public function testDimensionLimits(int $width, int $height, bool $accepted): void
    {
        self::assertSame($accepted, $this->policy->acceptsDimensions($width, $height));
    }

    /**
     * @return iterable<string, array{int, int, bool}>
     */
    public static function dimensions(): iterable
    {
        yield 'full camera frame' => [6000, 4000, true];
        yield 'one pixel over the megapixel cap' => [6001, 4000, false];
        yield 'wide panorama under the cap' => [12000, 1000, true];
        yield 'side over the cap' => [12001, 100, false];
        yield 'zero width' => [0, 100, false];
        yield 'negative height' => [100, -1, false];
    }

    public function testMegabytesRoundsUp(): void
    {
        self::assertSame(10, $this->policy->megabytes(10 * 1024 * 1024));
        self::assertSame(25, $this->policy->megabytes(25 * 1024 * 1024));
        self::assertSame(1, $this->policy->megabytes(1));
    }
}
