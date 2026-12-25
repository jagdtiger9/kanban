<?php

declare(strict_types=1);

namespace App\Wiki\Domain\ValueObject;

final readonly class WikiLinkData
{
    public function __construct(
        public ?string $targetSlug,
        public ?string $targetBlockId,
    ) {
    }
}
