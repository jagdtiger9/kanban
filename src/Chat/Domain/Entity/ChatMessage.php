<?php

declare(strict_types=1);

namespace App\Chat\Domain\Entity;

use Aljerom\SymfonyBoilerplate\DomainEvents\DomainEventAwareInterface;
use Aljerom\SymfonyBoilerplate\DomainEvents\EventStoreTrait;
use App\Chat\Domain\Event\ChatMessageDeleted;
use App\Chat\Domain\Event\ChatMessageEdited;
use App\Chat\Domain\Event\ChatMessagePosted;
use App\Chat\Domain\Exception\InvalidChatMessageException;
use App\Chat\Domain\ValueObject\ChatFile;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * One message of a board chat. A message carries text, one file, or both.
 */
#[ORM\Entity]
#[ORM\Table(name: 'chat_messages')]
#[ORM\Index(name: 'idx_chat_messages_project_created', columns: ['project_id', 'created_at', 'id'])]
final class ChatMessage implements DomainEventAwareInterface
{
    use EventStoreTrait;

    public const int MAX_BODY_LENGTH = 4096;

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    #[ORM\Column(type: 'uuid')]
    private UuidInterface $projectId;

    #[ORM\Column(type: 'uuid', nullable: true)]
    private ?UuidInterface $authorId; // @phpstan-ignore property.unusedType (nullable column nullified by DQL on user purge)

    #[ORM\Column(type: Types::TEXT)]
    private string $body;

    // no foreign key: a reply outlives the message it quotes and then shows "message deleted"
    #[ORM\Column(type: 'uuid', nullable: true)]
    private ?UuidInterface $replyToId;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $fileName;

    #[ORM\Column(type: Types::STRING, length: 255, unique: true, nullable: true)]
    private ?string $fileStorageKey;

    #[ORM\Column(type: Types::STRING, length: 127, nullable: true)]
    private ?string $fileMimeType;

    #[ORM\Column(type: Types::BIGINT, nullable: true)]
    private ?int $fileSizeBytes;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetimetz_micro', nullable: true, columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private ?\DateTimeImmutable $editedAt;

    private function __construct(
        UuidInterface $id,
        UuidInterface $projectId,
        UuidInterface $authorId,
        string $body,
        ?UuidInterface $replyToId,
        ?ChatFile $file,
        \DateTimeImmutable $createdAt,
    ) {
        $this->id = $id;
        $this->projectId = $projectId;
        $this->authorId = $authorId;
        $this->body = $body;
        $this->replyToId = $replyToId;
        $this->fileName = $file?->name;
        $this->fileStorageKey = $file?->storageKey;
        $this->fileMimeType = $file?->mimeType;
        $this->fileSizeBytes = $file?->sizeBytes;
        $this->createdAt = $createdAt;
        $this->editedAt = null;
    }

    public static function post(
        UuidInterface $id,
        UuidInterface $projectId,
        UuidInterface $authorId,
        string $body,
        ?UuidInterface $replyToId,
        ?ChatFile $file,
        \DateTimeImmutable $now,
    ): self {
        $body = self::normalizeBody($body);
        if ($body === '' && $file === null) {
            throw new InvalidChatMessageException('A message needs text or a file');
        }

        $message = new self($id, $projectId, $authorId, $body, $replyToId, $file, $now);
        $message->recordEvent(new ChatMessagePosted($projectId->toString(), $id->toString(), $authorId->toString()));

        return $message;
    }

    public function id(): UuidInterface
    {
        return $this->id;
    }

    public function projectId(): UuidInterface
    {
        return $this->projectId;
    }

    public function authorId(): ?UuidInterface
    {
        return $this->authorId;
    }

    public function isAuthoredBy(UuidInterface $userId): bool
    {
        return $this->authorId !== null && $this->authorId->equals($userId);
    }

    public function body(): string
    {
        return $this->body;
    }

    public function replyToId(): ?UuidInterface
    {
        return $this->replyToId;
    }

    public function file(): ?ChatFile
    {
        if ($this->fileStorageKey === null || $this->fileName === null || $this->fileMimeType === null) {
            return null;
        }

        return new ChatFile($this->fileName, $this->fileStorageKey, $this->fileMimeType, $this->fileSizeBytes ?? 0);
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function editedAt(): ?\DateTimeImmutable
    {
        return $this->editedAt;
    }

    public function edit(string $body, \DateTimeImmutable $now): void
    {
        $body = self::normalizeBody($body);
        if ($body === '' && $this->fileStorageKey === null) {
            throw new InvalidChatMessageException('A message needs text or a file');
        }
        if ($body === $this->body) {
            return;
        }

        $this->body = $body;
        $this->editedAt = $now;
        $this->recordEvent(new ChatMessageEdited(
            $this->projectId->toString(),
            $this->id->toString(),
            $this->authorId?->toString(),
        ));
    }

    /**
     * Records the event before the repository removes the row, so the file is
     * cleaned up and open chats refresh.
     */
    public function delete(?UuidInterface $actorId): void
    {
        $this->recordEvent(new ChatMessageDeleted(
            $this->projectId->toString(),
            $this->id->toString(),
            $this->fileStorageKey,
            $actorId?->toString(),
        ));
    }

    private static function normalizeBody(string $body): string
    {
        $body = trim($body);
        if (mb_strlen($body) > self::MAX_BODY_LENGTH) {
            throw new InvalidChatMessageException(sprintf(
                'A message can be at most %d characters long',
                self::MAX_BODY_LENGTH,
            ));
        }

        return $body;
    }
}
