<?php

declare(strict_types=1);

namespace App\Wiki\Domain\Port;

interface WikiPageStorage
{
    public function read(string $slug): ?string;

    public function write(string $slug, string $contents): void;

    public function exists(string $slug): bool;

    /** @return list<string> */
    public function slugs(): array;
}
