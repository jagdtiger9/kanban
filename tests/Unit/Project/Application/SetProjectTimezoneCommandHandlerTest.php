<?php

declare(strict_types=1);

namespace App\Tests\Unit\Project\Application;

use App\Project\Application\Message\Command\SetProjectTimezoneCommand;
use App\Project\Application\MessageHandler\SetProjectTimezoneCommandHandler;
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

final class SetProjectTimezoneCommandHandlerTest extends TestCase
{
    private ProjectRepository $projectRepository;
    private ProjectMemberRepository $memberRepository;
    private UserRepository $userRepository;

    protected function setUp(): void
    {
        $this->projectRepository = $this->createMock(ProjectRepository::class);
        $this->memberRepository = $this->createMock(ProjectMemberRepository::class);
        $this->userRepository = $this->createMock(UserRepository::class);
    }

    private function handler(?Project $project, ?ProjectMember $actorMembership): SetProjectTimezoneCommandHandler
    {
        $this->projectRepository->method('findById')->willReturn($project);
        $this->memberRepository->method('findByProjectAndUser')->willReturn($actorMembership);

        return new SetProjectTimezoneCommandHandler($this->projectRepository, new MembershipGuard($this->memberRepository, $this->userRepository));
    }

    public function testSetsTimezoneWhenActorIsAdmin(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $actorId = Uuid::uuid4();
        $admin = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Admin);
        $this->projectRepository->expects($this->once())->method('save')->with($project);

        $result = $this->handler($project, $admin)
            ->__invoke(new SetProjectTimezoneCommand((string) $project->id(), 'Europe/Paris', (string) $actorId));

        self::assertSame('Europe/Paris', $result->timezone());
    }

    public function testClearsTimezoneWithNullWhenActorIsAdmin(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $project->changeTimezone('Europe/Paris');
        $actorId = Uuid::uuid4();
        $admin = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Admin);

        $result = $this->handler($project, $admin)
            ->__invoke(new SetProjectTimezoneCommand((string) $project->id(), null, (string) $actorId));

        self::assertNull($result->timezone());
    }

    public function testThrowsWhenActorIsPlainMember(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $actorId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);

        $this->expectException(ProjectForbiddenException::class);

        $this->handler($project, $member)
            ->__invoke(new SetProjectTimezoneCommand((string) $project->id(), 'Europe/Paris', (string) $actorId));
    }

    public function testThrowsWhenProjectMissing(): void
    {
        $this->expectException(ProjectNotFoundException::class);

        $this->handler(null, null)
            ->__invoke(new SetProjectTimezoneCommand((string) Uuid::uuid4(), 'Europe/Paris', (string) Uuid::uuid4()));
    }
}
