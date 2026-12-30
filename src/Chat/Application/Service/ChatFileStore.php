<?php

declare(strict_types=1);

namespace App\Chat\Application\Service;

use App\Chat\Domain\ValueObject\ChatFile;
use App\Shared\Application\Media\MediaPolicy;
use App\Shared\Application\Storage\FileStorage;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Keeps the uploaded file as is: images arrive already compressed by the browser when the
 * user asked for it, so nothing is processed here.
 */
final class ChatFileStore
{
    public function __construct(
        private MediaPolicy $policy,
        private FileStorage $storage,
    ) {
    }

    public function store(UuidInterface $projectId, UuidInterface $messageId, UploadedFile $file): ChatFile
    {
        $mimeType = $file->getMimeType() ?? 'application/octet-stream';
        $storageKey = sprintf(
            'chat/%s/%s.%s',
            $projectId->toString(),
            $messageId->toString(),
            $this->policy->extensionFor($mimeType),
        );
        $this->storage->writeFromFile($storageKey, $file->getPathname());

        return new ChatFile($this->originalName($file), $storageKey, $mimeType, (int)$file->getSize());
    }

    private function originalName(UploadedFile $file): string
    {
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $name = trim((string)preg_replace('/[\x00-\x1F\x7F]/', '_', $name));
        if ($name === '' || $name === '.' || $name === '..') {
            return 'file';
        }

        return mb_substr($name, 0, 255);
    }
}
