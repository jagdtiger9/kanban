<?php

declare(strict_types=1);

namespace App\Chat\Application\Service;

use App\Project\Application\Service\MembershipGuard;
use App\Project\Domain\Entity\Project;
use App\Project\Domain\Enum\MemberRole;
use App\Project\Domain\Exception\ProjectArchivedException;
use App\Project\Domain\Exception\ProjectNotFoundException;
use App\Project\Domain\Repository\ProjectRepository;
use Ramsey\Uuid\UuidInterface;

/**
 * The chat follows board access: project members (and global admins) of an active board.
 */
final class ChatAccess
{
    public function __construct(
        private ProjectRepository $projectRepository,
        private MembershipGuard $guard,
    ) {
    }

    public function requireChat(UuidInterface $projectId, UuidInterface $actorId): Project
    {
        $project = $this->projectRepository->findById($projectId);
        if ($project === null) {
            throw new ProjectNotFoundException('Project not found');
        }
        $this->guard->requireMember($projectId, $actorId);
        if ($project->isArchived()) {
            throw new ProjectArchivedException('The board is archived, its chat is closed');
        }

        return $project;
    }

    public function isAdmin(UuidInterface $projectId, UuidInterface $actorId): bool
    {
        return $this->guard->effectiveRole($projectId, $actorId) === MemberRole::Admin;
    }

    public function requireAdmin(UuidInterface $projectId, UuidInterface $actorId): void
    {
        $this->guard->requireAdmin($projectId, $actorId);
    }
}
