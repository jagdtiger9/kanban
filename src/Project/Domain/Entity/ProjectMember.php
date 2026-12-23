<?php

declare(strict_types=1);

namespace App\Project\Domain\Entity;

use Aljerom\SymfonyBoilerplate\DomainEvents\DomainEventAwareInterface;
use Aljerom\SymfonyBoilerplate\DomainEvents\EventStoreTrait;
use App\Project\Domain\Enum\MemberRole;
use App\Project\Domain\Event\ProjectMemberAdded;
use App\Project\Domain\Event\ProjectMemberRoleChanged;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

#[ORM\Entity]
#[ORM\Table(name: 'project_members')]
#[ORM\UniqueConstraint(name: 'uniq_project_member', columns: ['project_id', 'user_id'])]
#[ORM\Index(name: 'idx_project_members_user_id', columns: ['user_id'])]
final class ProjectMember implements DomainEventAwareInterface
{
    use EventStoreTrait;

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    #[ORM\Column(type: 'uuid')]
    private UuidInterface $projectId;

    #[ORM\Column(type: 'uuid')]
    private UuidInterface $userId;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: MemberRole::class)]
    private MemberRole $role;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $isFavourite;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private \DateTimeImmutable $joinedAt;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE', nullable: true)]
    private ?\DateTimeImmutable $lastSeenAt;

    private function __construct(
        UuidInterface $id,
        UuidInterface $projectId,
        UuidInterface $userId,
        MemberRole $role,
        bool $isFavourite,
        \DateTimeImmutable $joinedAt,
    ) {
        $this->id = $id;
        $this->projectId = $projectId;
        $this->userId = $userId;
        $this->role = $role;
        $this->isFavourite = $isFavourite;
        $this->joinedAt = $joinedAt;
        $this->lastSeenAt = null;
    }

    public static function create(
        UuidInterface $id,
        UuidInterface $projectId,
        UuidInterface $userId,
        MemberRole $role,
        bool $isFavourite = false,
        ?UuidInterface $actorId = null,
    ): self {
        $member = new self($id, $projectId, $userId, $role, $isFavourite, new \DateTimeImmutable());
        if ($actorId !== null) {
            $member->recordEvent(new ProjectMemberAdded($projectId->toString(), $userId->toString(), $role, $actorId->toString()));
        }

        return $member;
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

    public function role(): MemberRole
    {
        return $this->role;
    }

    public function isAdmin(): bool
    {
        return $this->role === MemberRole::Admin;
    }

    public function isFavourite(): bool
    {
        return $this->isFavourite;
    }

    public function favourite(): void
    {
        $this->isFavourite = true;
    }

    public function unfavourite(): void
    {
        $this->isFavourite = false;
    }

    public function joinedAt(): \DateTimeImmutable
    {
        return $this->joinedAt;
    }

    public function lastSeenAt(): ?\DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    public function touchPresence(\DateTimeImmutable $at): void
    {
        if ($this->lastSeenAt !== null && $this->lastSeenAt >= $at) {
            return;
        }

        $this->lastSeenAt = $at;
    }

    public function changeRole(MemberRole $role, UuidInterface $actorId): void
    {
        if ($role === $this->role) {
            return;
        }

        $this->role = $role;
        $this->recordEvent(new ProjectMemberRoleChanged($this->projectId->toString(), $this->userId->toString(), $role, $actorId->toString()));
    }
}
