<?php

declare(strict_types=1);

namespace App\Chat\Domain\ValueObject;

final readonly class ChatFile
{
    public function __construct(
        public string $name,
        public string $storageKey,
        public string $mimeType,
        public int $sizeBytes,
    ) {
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mimeType, 'image/');
    }
}
