<?php

declare(strict_types=1);

namespace App\Project\Application\MessageHandler;

use App\Board\Domain\Repository\BoardRepository;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\ColumnRepository;
use App\Project\Application\Message\Command\HardDeleteProjectCommand;
use App\Project\Application\Service\MembershipGuard;
use App\Project\Domain\Exception\ProjectArchivedException;
use App\Project\Domain\Exception\ProjectNotEmptyException;
use App\Project\Domain\Exception\ProjectNotFoundException;
use App\Project\Domain\Repository\ProjectRepository;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * A project admin (or a global admin) deletes only an active (not archived) project without
 * cards (archived cards count too; empty columns do not).
 */
#[AsMessageHandler]
final class HardDeleteProjectCommandHandler
{
    public function __construct(
        private ProjectRepository $projectRepository,
        private MembershipGuard $guard,
        private BoardRepository $boardRepository,
        private ColumnRepository $columnRepository,
        private CardRepository $cardRepository,
    ) {
    }

    public function __invoke(HardDeleteProjectCommand $command): void
    {
        $projectId = Uuid::fromString($command->projectId);
        $actorId = Uuid::fromString($command->actorId);

        $project = $this->projectRepository->findById($projectId);
        if ($project === null) {
            throw new ProjectNotFoundException('Project not found');
        }

        // a global admin passes as a project admin, but the board rules below apply to everyone
        $this->guard->requireAdmin($projectId, $actorId);
        if ($project->isArchived()) {
            throw new ProjectArchivedException('An archived board cannot be deleted. Restore the board first.');
        }
        if ($this->cardCount($projectId) > 0) {
            throw new ProjectNotEmptyException(
                'The board has cards and cannot be deleted. Archive and delete all its cards first.',
            );
        }

        $this->projectRepository->remove($project);
    }

    private function cardCount(UuidInterface $projectId): int
    {
        $board = $this->boardRepository->findByProject($projectId);
        if ($board === null) {
            return 0;
        }

        $count = 0;
        foreach ($this->columnRepository->findByBoard($board->id()) as $column) {
            $count += $this->cardRepository->countByColumn($column->id());
        }

        return $count;
    }
}
