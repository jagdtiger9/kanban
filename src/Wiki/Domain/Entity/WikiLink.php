<?php

declare(strict_types=1);

namespace App\Wiki\Domain\Entity;

use App\Wiki\Domain\WikiSyntax;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

#[ORM\Entity]
#[ORM\Table(name: 'wiki_links')]
#[ORM\Index(name: 'idx_wiki_links_article_id', columns: ['article_id'])]
#[ORM\Index(name: 'idx_wiki_links_target_slug', columns: ['target_slug'])]
final class WikiLink
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    #[ORM\Column(type: 'uuid')]
    private UuidInterface $articleId;

    #[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
    private ?string $targetSlug;

    #[ORM\Column(type: Types::STRING, length: 32, nullable: true)]
    private ?string $targetBlockId;

    private function __construct(
        UuidInterface $id,
        UuidInterface $articleId,
        ?string $targetSlug,
        ?string $targetBlockId,
    ) {
        $this->id = $id;
        $this->articleId = $articleId;
        $this->targetSlug = $targetSlug;
        $this->targetBlockId = $targetBlockId;
    }

    public static function create(
        UuidInterface $id,
        UuidInterface $articleId,
        ?string $targetSlug,
        ?string $targetBlockId,
    ): self {
        if ($targetSlug === null && $targetBlockId === null) {
            throw new \InvalidArgumentException('Wiki link must target a slug, a block, or both');
        }
        if (
            $targetSlug !== null
            && (strlen($targetSlug) > WikiSyntax::SLUG_MAX_LENGTH
                || preg_match(WikiSyntax::SLUG_PATTERN, $targetSlug) !== 1)
        ) {
            throw new \InvalidArgumentException('Wiki link target slug must be lowercase kebab-case, max 100 characters');
        }
        if ($targetBlockId !== null && preg_match(WikiSyntax::BLOCK_ID_PATTERN, $targetBlockId) !== 1) {
            throw new \InvalidArgumentException('Wiki link target block ID must be 3-32 letters, digits or hyphens');
        }

        return new self($id, $articleId, $targetSlug, $targetBlockId);
    }

    public function id(): UuidInterface
    {
        return $this->id;
    }

    public function articleId(): UuidInterface
    {
        return $this->articleId;
    }

    public function targetSlug(): ?string
    {
        return $this->targetSlug;
    }

    public function targetBlockId(): ?string
    {
        return $this->targetBlockId;
    }

    public function targetKey(): string
    {
        if ($this->targetSlug === null) {
            return '#' . $this->targetBlockId;
        }
        if ($this->targetBlockId === null) {
            return $this->targetSlug;
        }

        return $this->targetSlug . '#' . $this->targetBlockId;
    }
}
