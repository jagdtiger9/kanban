<?php

declare(strict_types=1);

namespace App\Tests\Unit\Project\Application;

use App\Board\Domain\Entity\Board;
use App\Board\Domain\Entity\Column;
use App\Board\Domain\Repository\BoardRepository;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\ColumnRepository;
use App\Project\Application\Message\Command\HardDeleteProjectCommand;
use App\Project\Application\MessageHandler\HardDeleteProjectCommandHandler;
use App\Project\Application\Service\MembershipGuard;
use App\Project\Domain\Entity\Project;
use App\Project\Domain\Entity\ProjectMember;
use App\Project\Domain\Enum\MemberRole;
use App\Project\Domain\Exception\ProjectForbiddenException;
use App\Project\Domain\Exception\ProjectArchivedException;
use App\Project\Domain\Exception\ProjectNotEmptyException;
use App\Project\Domain\Exception\ProjectNotFoundException;
use App\Project\Domain\Repository\ProjectMemberRepository;
use App\Project\Domain\Repository\ProjectRepository;
use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class HardDeleteProjectCommandHandlerTest extends TestCase
{
    private ProjectRepository $projectRepository;
    private ProjectMemberRepository $memberRepository;
    private UserRepository $userRepository;
    private CardRepository $cardRepository;

    protected function setUp(): void
    {
        $this->projectRepository = $this->createMock(ProjectRepository::class);
        $this->memberRepository = $this->createMock(ProjectMemberRepository::class);
        $this->userRepository = $this->createMock(UserRepository::class);
        $this->cardRepository = $this->createMock(CardRepository::class);
    }

    /**
     * @param int $cardsPerColumn cards (active and archived) in each of the two columns
     */
    private function handler(?Project $project, ?User $actor, ?ProjectMember $membership, int $cardsPerColumn = 0): HardDeleteProjectCommandHandler
    {
        $this->projectRepository->method('findById')->willReturn($project);
        $this->userRepository->method('findById')->willReturn($actor);
        $this->memberRepository->method('findByProjectAndUser')->willReturn($membership);

        $board = Board::create(Uuid::uuid4(), $project?->id() ?? Uuid::uuid4(), 'B');
        $boardRepository = $this->createMock(BoardRepository::class);
        $boardRepository->method('findByProject')->willReturn($board);
        $columnRepository = $this->createMock(ColumnRepository::class);
        $columnRepository->method('findByBoard')->willReturn([
            Column::create(Uuid::uuid4(), $board->id(), 'To do', 0),
            Column::create(Uuid::uuid4(), $board->id(), 'Done', 1),
        ]);
        $this->cardRepository->method('countByColumn')->willReturn($cardsPerColumn);

        return new HardDeleteProjectCommandHandler(
            $this->projectRepository,
            new MembershipGuard($this->memberRepository, $this->userRepository),
            $boardRepository,
            $columnRepository,
            $this->cardRepository,
        );
    }

    private function user(bool $globalAdmin): User
    {
        $user = User::create(Uuid::uuid4(), 'user@example.com', 'hash', 'User');
        if ($globalAdmin) {
            $user->promoteToGlobalAdmin();
        }

        return $user;
    }

    private function archivedProject(): Project
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $project->archive(Uuid::uuid4());

        return $project;
    }

    private function membership(Project $project, UuidInterface $userId, MemberRole $role): ProjectMember
    {
        return ProjectMember::create(Uuid::uuid4(), $project->id(), $userId, $role);
    }

    private function delete(HardDeleteProjectCommandHandler $handler, Project $project, User $actor): void
    {
        $handler->__invoke(new HardDeleteProjectCommand((string) $project->id(), (string) $actor->id()));
    }

    public function testGlobalAdminRemovesEmptyProjectWithoutMembership(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $actor = $this->user(true);
        $this->projectRepository->expects($this->once())->method('remove')->with($project);

        $this->delete($this->handler($project, $actor, null), $project, $actor);
    }

    public function testGlobalAdminCannotRemoveProjectWithCards(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $actor = $this->user(true);
        $this->projectRepository->expects($this->never())->method('remove');

        $this->expectException(ProjectNotEmptyException::class);

        $this->delete($this->handler($project, $actor, null, 3), $project, $actor);
    }

    public function testProjectAdminRemovesActiveEmptyProject(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $actor = $this->user(false);
        $this->projectRepository->expects($this->once())->method('remove')->with($project);

        $this->delete(
            $this->handler($project, $actor, $this->membership($project, $actor->id(), MemberRole::Admin)),
            $project,
            $actor,
        );
    }

    public function testProjectAdminCannotRemoveArchivedProject(): void
    {
        $project = $this->archivedProject();
        $actor = $this->user(false);
        $this->projectRepository->expects($this->never())->method('remove');

        $this->expectException(ProjectArchivedException::class);

        $this->delete(
            $this->handler($project, $actor, $this->membership($project, $actor->id(), MemberRole::Admin)),
            $project,
            $actor,
        );
    }

    public function testProjectAdminCannotRemoveProjectWithCards(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $actor = $this->user(false);
        $this->projectRepository->expects($this->never())->method('remove');

        $this->expectException(ProjectNotEmptyException::class);

        $this->delete(
            $this->handler($project, $actor, $this->membership($project, $actor->id(), MemberRole::Admin), 1),
            $project,
            $actor,
        );
    }

    public function testMemberCannotRemoveProject(): void
    {
        $project = $this->archivedProject();
        $actor = $this->user(false);
        $this->projectRepository->expects($this->never())->method('remove');

        $this->expectException(ProjectForbiddenException::class);

        $this->delete(
            $this->handler($project, $actor, $this->membership($project, $actor->id(), MemberRole::Member)),
            $project,
            $actor,
        );
    }

    public function testOutsiderCannotRemoveProject(): void
    {
        $project = $this->archivedProject();
        $actor = $this->user(false);
        $this->projectRepository->expects($this->never())->method('remove');

        $this->expectException(ProjectForbiddenException::class);

        $this->delete($this->handler($project, $actor, null), $project, $actor);
    }

    public function testThrowsWhenProjectMissing(): void
    {
        $actor = $this->user(true);

        $this->expectException(ProjectNotFoundException::class);

        $this->handler(null, $actor, null)
            ->__invoke(new HardDeleteProjectCommand((string) Uuid::uuid4(), (string) $actor->id()));
    }
}
