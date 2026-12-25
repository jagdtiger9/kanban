<?php

declare(strict_types=1);

namespace App\Wiki\Domain\Entity;

use App\Wiki\Domain\Exception\WikiEditConflictException;
use App\Wiki\Domain\WikiSyntax;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

#[ORM\Entity]
#[ORM\Table(name: 'wiki_articles')]
final class WikiArticle
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    #[ORM\Column(type: Types::STRING, length: 100, unique: true)]
    private string $slug;

    #[ORM\Column(type: Types::STRING, length: 200)]
    private string $title;

    #[ORM\Column(type: Types::STRING, length: 32)]
    private string $contentHash;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private \DateTimeImmutable $updatedAt;

    private function __construct(
        UuidInterface $id,
        string $slug,
        string $title,
        string $contentHash,
        \DateTimeImmutable $createdAt,
    ) {
        $this->id = $id;
        $this->slug = $slug;
        $this->title = $title;
        $this->contentHash = $contentHash;
        $this->createdAt = $createdAt;
        $this->updatedAt = $createdAt;
    }

    public static function create(
        UuidInterface $id,
        string $slug,
        string $title,
        string $contentHash,
        ?string $expectedHash = null,
    ): self {
        if ($expectedHash !== null && $expectedHash !== '') {
            throw new WikiEditConflictException('Wiki article already exists');
        }

        $title = self::normalizeTitle($title);
        self::assertSlug($slug);
        self::assertContentHash($contentHash);

        return new self($id, $slug, $title, $contentHash, new \DateTimeImmutable());
    }

    public function revise(?string $expectedHash, string $title, string $contentHash): void
    {
        if ($expectedHash !== $this->contentHash) {
            throw new WikiEditConflictException('Wiki article has changed since it was loaded');
        }

        $title = self::normalizeTitle($title);
        self::assertContentHash($contentHash);
        if ($title === $this->title && $contentHash === $this->contentHash) {
            return;
        }

        $this->title = $title;
        $this->contentHash = $contentHash;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function id(): UuidInterface
    {
        return $this->id;
    }

    public function slug(): string
    {
        return $this->slug;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function contentHash(): string
    {
        return $this->contentHash;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private static function assertSlug(string $slug): void
    {
        if (
            strlen($slug) > WikiSyntax::SLUG_MAX_LENGTH
            || preg_match(WikiSyntax::SLUG_PATTERN, $slug) !== 1
        ) {
            throw new \InvalidArgumentException('Wiki slug must be lowercase kebab-case, max 100 characters');
        }
    }

    private static function normalizeTitle(string $title): string
    {
        $title = trim($title);
        if ($title === '') {
            throw new \InvalidArgumentException('Wiki title must not be blank');
        }
        if (preg_match('/[\r\n]/', $title) === 1) {
            throw new \InvalidArgumentException('Wiki title must be a single line');
        }
        if (mb_strlen($title, 'UTF-8') > WikiSyntax::TITLE_MAX_LENGTH) {
            throw new \InvalidArgumentException('Wiki title must not exceed 200 characters');
        }

        return $title;
    }

    private static function assertContentHash(string $contentHash): void
    {
        if (preg_match(WikiSyntax::CONTENT_HASH_PATTERN, $contentHash) !== 1) {
            throw new \InvalidArgumentException('Wiki content hash must be 16 lowercase hex characters');
        }
    }
}
