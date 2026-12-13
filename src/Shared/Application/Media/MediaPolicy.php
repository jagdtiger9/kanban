<?php

declare(strict_types=1);

namespace App\Shared\Application\Media;

use InvalidArgumentException;

final class MediaPolicy
{
    public const int MAX_IMAGE_BYTES = 10 * 1024 * 1024;
    public const int MAX_DOCUMENT_BYTES = 25 * 1024 * 1024;
    public const int MAX_MEDIA_BYTES = 100 * 1024 * 1024;
    public const int MAX_AVATAR_BYTES = 5 * 1024 * 1024;

    public const int MAX_FILES_PER_COMMENT = 5;
    public const int MAX_BYTES_PER_COMMENT = 50 * 1024 * 1024;
    public const int MAX_FILES_PER_CARD = 20;
    public const int MAX_BYTES_PER_CARD = 200 * 1024 * 1024;
    public const int MAX_FILES_PER_REQUEST = 8;
    public const int MAX_BYTES_PER_REQUEST = 175 * 1024 * 1024;

    public const int MAX_IMAGE_SIDE = 12000;
    public const int MAX_IMAGE_PIXELS = 24_000_000;
    public const int THUMBNAIL_BOX = 480;
    public const int AVATAR_SIZE = 512;
    public const int WEBP_QUALITY = 82;
    public const int TEXT_PREVIEW_BYTES = 256 * 1024;

    private const array MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/avif' => 'avif',
        'image/svg+xml' => 'svg',
        'image/vnd.adobe.photoshop' => 'psd',
        'image/vnd.microsoft.icon' => 'ico',
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.ms-powerpoint' => 'ppt',
        'text/plain' => 'txt',
        'text/csv' => 'csv',
        'text/markdown' => 'md',
        'text/calendar' => 'ics',
        'text/vcard' => 'vcf',
        'text/x-vcard' => 'vcf',
        'application/json' => 'json',
        'text/rtf' => 'rtf',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        'application/vnd.oasis.opendocument.text' => 'odt',
        'application/vnd.oasis.opendocument.spreadsheet' => 'ods',
        'application/vnd.oasis.opendocument.presentation' => 'odp',
        'audio/mpeg' => 'mp3',
        'audio/x-wav' => 'wav',
        'audio/wav' => 'wav',
        'audio/ogg' => 'ogg',
        'application/ogg' => 'ogg',
        'audio/x-hx-aac-adts' => 'aac',
        'audio/aac' => 'aac',
        'audio/flac' => 'flac',
        'audio/x-flac' => 'flac',
        'video/mp4' => 'mp4',
        'video/x-msvideo' => 'avi',
        'video/x-matroska' => 'mkv',
        'video/quicktime' => 'mov',
        'video/x-ms-asf' => 'wmv',
        'video/x-ms-wmv' => 'wmv',
        'video/webm' => 'webm',
        'application/zip' => 'zip',
        'application/x-7z-compressed' => '7z',
        'application/x-tar' => 'tar',
        'application/gzip' => 'gz',
        'application/x-gzip' => 'gz',
    ];

    public function accepts(string $mimeType): bool
    {
        return isset(self::MIME_EXTENSIONS[$mimeType]);
    }

    public function isImage(string $mimeType): bool
    {
        return in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'], true);
    }

    public function isText(string $mimeType): bool
    {
        return in_array($mimeType, [
            'text/plain',
            'text/csv',
            'text/markdown',
            'text/calendar',
            'text/vcard',
            'text/x-vcard',
            'application/json',
        ], true);
    }

    public function isMedia(string $mimeType): bool
    {
        return str_starts_with($mimeType, 'audio/')
            || str_starts_with($mimeType, 'video/')
            || in_array($mimeType, ['image/vnd.adobe.photoshop', 'application/ogg'], true);
    }

    public function extensionFor(string $mimeType): string
    {
        return self::MIME_EXTENSIONS[$mimeType]
            ?? throw new InvalidArgumentException(sprintf('Unsupported MIME type "%s".', $mimeType));
    }

    public function maxBytes(string $mimeType): int
    {
        if ($this->isImage($mimeType)) {
            return self::MAX_IMAGE_BYTES;
        }

        return $this->isMedia($mimeType) ? self::MAX_MEDIA_BYTES : self::MAX_DOCUMENT_BYTES;
    }

    public function acceptsDimensions(int $width, int $height): bool
    {
        return $width > 0
            && $height > 0
            && $width <= self::MAX_IMAGE_SIDE
            && $height <= self::MAX_IMAGE_SIDE
            && $width * $height <= self::MAX_IMAGE_PIXELS;
    }

    public function megabytes(int $bytes): int
    {
        return (int) ceil($bytes / 1024 / 1024);
    }
}
