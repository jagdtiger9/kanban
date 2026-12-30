<?php

declare(strict_types=1);

namespace App\Chat\Domain\Entity;

use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * How far a user has read a board chat; messages after it count as unread.
 */
#[ORM\Entity]
#[ORM\Table(name: 'chat_read_marks')]
#[ORM\UniqueConstraint(name: 'uniq_chat_read_marks_project_user', columns: ['project_id', 'user_id'])]
final class ChatReadMark
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    #[ORM\Column(type: 'uuid')]
    private UuidInterface $projectId;

    #[ORM\Column(type: 'uuid')]
    private UuidInterface $userId;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private \DateTimeImmutable $lastReadAt;

    private function __construct(UuidInterface $id, UuidInterface $projectId, UuidInterface $userId, \DateTimeImmutable $lastReadAt)
    {
        $this->id = $id;
        $this->projectId = $projectId;
        $this->userId = $userId;
        $this->lastReadAt = $lastReadAt;
    }

    public static function create(UuidInterface $id, UuidInterface $projectId, UuidInterface $userId, \DateTimeImmutable $at): self
    {
        return new self($id, $projectId, $userId, $at);
    }

    public function id(): UuidInterface
    {
        return $this->id;
    }

    public function projectId(): UuidInterface
    {
        return $this->projectId;
    }

    public function userId(): UuidInterface
    {
        return $this->userId;
    }

    public function lastReadAt(): \DateTimeImmutable
    {
        return $this->lastReadAt;
    }

    /** Read marks only move forward: a late request from another tab must not bring unread back. */
    public function markReadUntil(\DateTimeImmutable $at): void
    {
        if ($at > $this->lastReadAt) {
            $this->lastReadAt = $at;
        }
    }
}
