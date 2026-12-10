<?php

declare(strict_types=1);

namespace App\Tests\Unit\Board\Application;

use App\Board\Application\Message\Command\PinProjectBaselineCommand;
use App\Board\Application\MessageHandler\PinProjectBaselineCommandHandler;
use App\Board\Domain\Entity\ProjectView;
use App\Board\Domain\Repository\ProjectViewRepository;
use App\Project\Application\Service\MembershipGuard;
use App\Project\Domain\Entity\Project;
use App\Project\Domain\Entity\ProjectMember;
use App\Project\Domain\Enum\MemberRole;
use App\Project\Domain\Exception\ProjectForbiddenException;
use App\Project\Domain\Exception\ProjectNotFoundException;
use App\Project\Domain\Repository\ProjectMemberRepository;
use App\Project\Domain\Repository\ProjectRepository;
use App\User\Domain\Repository\UserRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class PinProjectBaselineCommandHandlerTest extends TestCase
{
    private ProjectRepository $projectRepository;
    private ProjectMemberRepository $memberRepository;
    private UserRepository $userRepository;
    private ProjectViewRepository $projectViewRepository;
    private PinProjectBaselineCommandHandler $handler;

    protected function setUp(): void
    {
        $this->projectRepository = $this->createMock(ProjectRepository::class);
        $this->memberRepository = $this->createMock(ProjectMemberRepository::class);
        $this->userRepository = $this->createMock(UserRepository::class);
        $this->projectViewRepository = $this->createMock(ProjectViewRepository::class);

        $this->handler = new PinProjectBaselineCommandHandler(
            $this->projectRepository,
            new MembershipGuard($this->memberRepository, $this->userRepository),
            $this->projectViewRepository,
        );
    }

    private function pin(string $projectId, string $actorId): ProjectView
    {
        return $this->handler->__invoke(new PinProjectBaselineCommand($projectId, $actorId));
    }

    public function testCreatesBaselineWhenMissing(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $actorId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);

        $this->projectRepository->method('findById')->willReturn($project);
        $this->memberRepository->method('findByProjectAndUser')->willReturn($member);
        $this->projectViewRepository->method('findByUserAndProject')->willReturn(null);

        $saved = null;
        $this->projectViewRepository->expects($this->once())->method('save')
            ->with($this->callback(static function (ProjectView $view) use (&$saved, $actorId, $project): bool {
                $saved = $view;

                return $view->userId()->equals($actorId) && $view->projectId()->equals($project->id());
            }));

        $result = $this->pin((string) $project->id(), (string) $actorId);

        self::assertSame($saved, $result);
    }

    public function testReturnsExistingBaselineWithoutSaving(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $actorId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);
        $baseline = ProjectView::create(Uuid::uuid4(), $actorId, $project->id());

        $this->projectRepository->method('findById')->willReturn($project);
        $this->memberRepository->method('findByProjectAndUser')->willReturn($member);
        $this->projectViewRepository->method('findByUserAndProject')->willReturn($baseline);
        $this->projectViewRepository->expects($this->never())->method('save');

        self::assertSame($baseline, $this->pin((string) $project->id(), (string) $actorId));
    }

    public function testThrowsWhenProjectMissing(): void
    {
        $this->projectRepository->method('findById')->willReturn(null);

        $this->expectException(ProjectNotFoundException::class);

        $this->pin((string) Uuid::uuid4(), (string) Uuid::uuid4());
    }

    public function testThrowsWhenActorIsNotMember(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');

        $this->projectRepository->method('findById')->willReturn($project);
        $this->memberRepository->method('findByProjectAndUser')->willReturn(null);

        $this->expectException(ProjectForbiddenException::class);

        $this->pin((string) $project->id(), (string) Uuid::uuid4());
    }
}
