<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Application;

use App\Shared\Application\Storage\Exception\FileNotFoundException;
use App\Shared\Application\Storage\FileStorage;

final class InMemoryFileStorage implements FileStorage
{
    /** @var array<string, string> */
    public array $files = [];

    public function write(string $key, string $contents): void
    {
        $this->files[$key] = $contents;
    }

    public function writeFromFile(string $key, string $sourcePath): void
    {
        $this->files[$key] = (string)file_get_contents($sourcePath);
    }

    public function open(string $key)
    {
        $stream = fopen('php://memory', 'r+');
        if ($stream === false) {
            throw new \RuntimeException('Cannot open memory stream');
        }
        fwrite($stream, $this->read($key));
        rewind($stream);

        return $stream;
    }

    public function read(string $key): string
    {
        return $this->files[$key] ?? throw new FileNotFoundException($key);
    }

    public function exists(string $key): bool
    {
        return isset($this->files[$key]);
    }

    public function lastModified(string $key): ?\DateTimeImmutable
    {
        return null;
    }

    public function delete(string $key): void
    {
        unset($this->files[$key]);
    }

    public function keys(string $prefix = ''): array
    {
        return array_values(array_filter(array_keys($this->files), static fn(string $k): bool => str_starts_with($k, $prefix)));
    }
}
