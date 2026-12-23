<?php

declare(strict_types=1);

namespace App\Project\Domain\Event;

use Aljerom\SymfonyBoilerplate\DomainEvents\DomainEventInterface;
use Aljerom\SymfonyBoilerplate\DomainEvents\DomainEventTrait;
use App\Project\Domain\Enum\MemberRole;

final class ProjectMemberAdded implements DomainEventInterface
{
    use DomainEventTrait;

    public function __construct(
        public string $projectId,
        public string $userId,
        public MemberRole $role,
        string $actorId,
    ) {
        $this->initEvent($projectId, $actorId);
    }
}
