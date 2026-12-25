<?php

declare(strict_types=1);

namespace App\Tests\Integration\Wiki\Infrastructure;

use App\Shared\Infrastructure\Storage\LocalFileStorage;
use App\Wiki\Infrastructure\Storage\FileStorageWikiPageStorage;
use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class FileStorageWikiPageStorageTest extends TestCase
{
    private string $directory;
    private LocalFileStorage $files;
    private FileStorageWikiPageStorage $storage;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/kanban-wiki-' . bin2hex(random_bytes(8));
        $this->files = new LocalFileStorage($this->directory);
        $this->storage = new FileStorageWikiPageStorage($this->files);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->directory);
    }

    public function testWriteReadExistsAndListSlugs(): void
    {
        self::assertNull($this->storage->read('missing-page'));
        self::assertFalse($this->storage->exists('missing-page'));
        self::assertSame([], $this->storage->slugs());

        $contents = "# Getting Started\n\nHello wiki\n";
        $this->storage->write('getting-started', $contents);

        self::assertTrue($this->storage->exists('getting-started'));
        self::assertSame($contents, $this->storage->read('getting-started'));
        self::assertSame($contents, $this->files->read('wiki/getting-started.md'));

        $this->storage->write('api-reference', "# API Reference\n");

        self::assertSame(['api-reference', 'getting-started'], $this->storage->slugs());

        $this->storage->write('getting-started', "# Updated\n");

        self::assertSame("# Updated\n", $this->storage->read('getting-started'));
        self::assertSame(['api-reference', 'getting-started'], $this->storage->slugs());
    }

    public function testSlugsIgnoresFilesThatAreNotWikiPages(): void
    {
        $this->files->write('wiki/valid-slug.md', 'ok');
        $this->files->write('wiki/not-markdown.txt', 'skip');
        $this->files->write('wiki/Invalid_Slug.md', 'skip');
        file_put_contents($this->directory . '/wiki/-leading-hyphen.md', 'skip');
        $this->files->write('wiki/nested/page.md', 'skip');
        $this->files->write('attachments/valid-slug.md', 'skip');
        $this->files->write('wiki/' . str_repeat('a', 101) . '.md', 'skip');

        self::assertSame(['valid-slug'], $this->storage->slugs());
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($directory);
    }
}
