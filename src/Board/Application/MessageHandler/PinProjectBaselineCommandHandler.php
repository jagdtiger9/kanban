<?php

declare(strict_types=1);

namespace App\Board\Application\MessageHandler;

use App\Board\Application\Message\Command\PinProjectBaselineCommand;
use App\Board\Domain\Entity\ProjectView;
use App\Board\Domain\Repository\ProjectViewRepository;
use App\Project\Application\Service\MembershipGuard;
use App\Project\Domain\Exception\ProjectNotFoundException;
use App\Project\Domain\Repository\ProjectRepository;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class PinProjectBaselineCommandHandler
{
    public function __construct(
        private ProjectRepository $projectRepository,
        private MembershipGuard $guard,
        private ProjectViewRepository $projectViewRepository,
    ) {
    }

    public function __invoke(PinProjectBaselineCommand $command): ProjectView
    {
        $projectId = Uuid::fromString($command->projectId);
        $actorId = Uuid::fromString($command->actorId);

        if ($this->projectRepository->findById($projectId) === null) {
            throw new ProjectNotFoundException('Project not found');
        }
        $this->guard->requireMember($projectId, $actorId);

        $baseline = $this->projectViewRepository->findByUserAndProject($actorId, $projectId);
        if ($baseline !== null) {
            return $baseline;
        }

        $baseline = ProjectView::create(Uuid::uuid4(), $actorId, $projectId);
        $this->projectViewRepository->save($baseline);

        return $baseline;
    }
}
