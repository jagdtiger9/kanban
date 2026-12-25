<?php

declare(strict_types=1);

namespace App\Wiki\Infrastructure\Storage;

use App\Shared\Application\Storage\Exception\FileNotFoundException;
use App\Shared\Application\Storage\FileStorage;
use App\Wiki\Domain\Port\WikiPageStorage;
use App\Wiki\Domain\WikiSyntax;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(WikiPageStorage::class)]
final readonly class FileStorageWikiPageStorage implements WikiPageStorage
{
    private const string PREFIX = 'wiki';

    public function __construct(private FileStorage $storage)
    {
    }

    public function read(string $slug): ?string
    {
        try {
            return $this->storage->read($this->key($slug));
        } catch (FileNotFoundException) {
            return null;
        }
    }

    public function write(string $slug, string $contents): void
    {
        $this->storage->write($this->key($slug), $contents);
    }

    public function exists(string $slug): bool
    {
        return $this->storage->exists($this->key($slug));
    }

    public function slugs(): array
    {
        $slugs = [];

        foreach ($this->storage->keys(self::PREFIX) as $key) {
            if (!str_starts_with($key, self::PREFIX . '/') || !str_ends_with($key, '.md')) {
                continue;
            }

            $slug = substr($key, strlen(self::PREFIX) + 1, -3);
            if (
                strlen($slug) > WikiSyntax::SLUG_MAX_LENGTH
                || preg_match(WikiSyntax::SLUG_PATTERN, $slug) !== 1
            ) {
                continue;
            }

            $slugs[] = $slug;
        }

        sort($slugs);

        return $slugs;
    }

    private function key(string $slug): string
    {
        return self::PREFIX . '/' . $slug . '.md';
    }
}
