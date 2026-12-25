<?php

declare(strict_types=1);

namespace App\Wiki\Domain\ValueObject;

final readonly class WikiDocument
{
    /**
     * @param list<WikiBlockData> $blocks
     * @param list<WikiLinkData> $links
     */
    public function __construct(
        private string $title,
        private string $content,
        private string $fileContents,
        private array $blocks,
        private array $links,
    ) {
    }

    public function title(): string
    {
        return $this->title;
    }

    public function content(): string
    {
        return $this->content;
    }

    public function fileContents(): string
    {
        return $this->fileContents;
    }

    public function contentHash(): string
    {
        return hash('xxh3', $this->fileContents);
    }

    /** @return list<WikiBlockData> */
    public function blocks(): array
    {
        return $this->blocks;
    }

    /** @return list<WikiLinkData> */
    public function links(): array
    {
        return $this->links;
    }
}
