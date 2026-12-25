<?php

declare(strict_types=1);

namespace App\Wiki\Domain\ValueObject;

final readonly class WikiBlockData
{
    public function __construct(
        public string $blockId,
        public string $previewText,
    ) {
    }
}
