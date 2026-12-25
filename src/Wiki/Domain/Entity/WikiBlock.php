<?php

declare(strict_types=1);

namespace App\Wiki\Domain\Entity;

use App\Wiki\Domain\WikiSyntax;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

#[ORM\Entity]
#[ORM\Table(name: 'wiki_blocks')]
#[ORM\UniqueConstraint(name: 'uniq_wiki_blocks_article_block', columns: ['article_id', 'block_id'])]
final class WikiBlock
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    #[ORM\Column(type: 'uuid')]
    private UuidInterface $articleId;

    #[ORM\Column(type: Types::STRING, length: 32)]
    private string $blockId;

    #[ORM\Column(type: Types::STRING, length: 160)]
    private string $previewText;

    private function __construct(
        UuidInterface $id,
        UuidInterface $articleId,
        string $blockId,
        string $previewText,
    ) {
        $this->id = $id;
        $this->articleId = $articleId;
        $this->blockId = $blockId;
        $this->previewText = $previewText;
    }

    public static function create(
        UuidInterface $id,
        UuidInterface $articleId,
        string $blockId,
        string $previewText,
    ): self {
        if (preg_match(WikiSyntax::BLOCK_ID_PATTERN, $blockId) !== 1) {
            throw new \InvalidArgumentException('Block ID must be 3-32 letters, digits or hyphens');
        }
        if (mb_strlen($previewText, 'UTF-8') > WikiSyntax::PREVIEW_MAX_LENGTH) {
            throw new \InvalidArgumentException('Block preview must not exceed 120 characters');
        }

        return new self($id, $articleId, $blockId, $previewText);
    }

    public function id(): UuidInterface
    {
        return $this->id;
    }

    public function articleId(): UuidInterface
    {
        return $this->articleId;
    }

    public function blockId(): string
    {
        return $this->blockId;
    }

    public function previewText(): string
    {
        return $this->previewText;
    }
}
