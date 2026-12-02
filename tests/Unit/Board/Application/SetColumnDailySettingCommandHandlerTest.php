<?php

declare(strict_types=1);

namespace App\Tests\Unit\Board\Application;

use App\Board\Application\Message\Command\SetColumnDailySettingCommand;
use App\Board\Application\MessageHandler\SetColumnDailySettingCommandHandler;
use App\Board\Domain\Entity\Board;
use App\Board\Domain\Entity\Column;
use App\Board\Domain\Entity\ColumnDailySetting;
use App\Board\Domain\Enum\ColumnKind;
use App\Board\Domain\Enum\DailyTasksMode;
use App\Board\Domain\Exception\CardKindMismatchException;
use App\Board\Domain\Exception\ColumnNotFoundException;
use App\Board\Domain\Repository\BoardRepository;
use App\Board\Domain\Repository\ColumnDailySettingRepository;
use App\Board\Domain\Repository\ColumnRepository;
use App\Project\Application\Service\MembershipGuard;
use App\Project\Domain\Entity\Project;
use App\Project\Domain\Entity\ProjectMember;
use App\Project\Domain\Enum\MemberRole;
use App\Project\Domain\Exception\ProjectForbiddenException;
use App\Project\Domain\Repository\ProjectMemberRepository;
use App\User\Domain\Repository\UserRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class SetColumnDailySettingCommandHandlerTest extends TestCase
{
    private ColumnRepository $columnRepository;
    private BoardRepository $boardRepository;
    private ColumnDailySettingRepository $settingRepository;
    private ProjectMemberRepository $memberRepository;
    private UserRepository $userRepository;

    protected function setUp(): void
    {
        $this->columnRepository = $this->createMock(ColumnRepository::class);
        $this->boardRepository = $this->createMock(BoardRepository::class);
        $this->settingRepository = $this->createMock(ColumnDailySettingRepository::class);
        $this->memberRepository = $this->createMock(ProjectMemberRepository::class);
        $this->userRepository = $this->createMock(UserRepository::class);
    }

    private function handler(
        ?Column $column,
        ?Board $board,
        ?ProjectMember $actorMembership,
        ?ColumnDailySetting $existing = null,
    ): SetColumnDailySettingCommandHandler {
        $this->columnRepository->method('findById')->willReturn($column);
        $this->boardRepository->method('findById')->willReturn($board);
        $this->memberRepository->method('findByProjectAndUser')->willReturn($actorMembership);
        $this->settingRepository->method('findByUserAndColumn')->willReturn($existing);

        return new SetColumnDailySettingCommandHandler(
            $this->columnRepository,
            $this->boardRepository,
            $this->settingRepository,
            new MembershipGuard($this->memberRepository, $this->userRepository),
        );
    }

    /**
     * @return array{0: Project, 1: Board, 2: Column}
     */
    private function context(ColumnKind $kind = ColumnKind::Task): array
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $column = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0, $kind);

        return [$project, $board, $column];
    }

    public function testCreatesSetting(): void
    {
        [$project, $board, $column] = $this->context();
        $actorId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);

        $saved = null;
        $this->settingRepository->expects($this->once())->method('save')
            ->with($this->callback(static function (ColumnDailySetting $setting) use (&$saved): bool {
                $saved = $setting;

                return true;
            }));

        $result = $this->handler($column, $board, $member)
            ->__invoke(new SetColumnDailySettingCommand((string)$column->id(), 'all', (string)$actorId));

        self::assertSame(['columnId' => (string)$column->id(), 'dailyTasks' => 'all'], $result);
        self::assertInstanceOf(ColumnDailySetting::class, $saved);
        self::assertSame(DailyTasksMode::All, $saved->mode());
        self::assertSame($actorId->toString(), $saved->userId()->toString());
        self::assertSame($column->id()->toString(), $saved->columnId()->toString());
    }

    public function testUpdatesExistingSetting(): void
    {
        [$project, $board, $column] = $this->context();
        $actorId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);
        $setting = ColumnDailySetting::create(Uuid::uuid4(), $actorId, $column->id(), DailyTasksMode::All);

        $this->settingRepository->expects($this->once())->method('save')->with($setting);

        $result = $this->handler($column, $board, $member, $setting)
            ->__invoke(new SetColumnDailySettingCommand((string)$column->id(), 'assigned', (string)$actorId));

        self::assertSame(DailyTasksMode::Assigned, $setting->mode());
        self::assertSame(['columnId' => (string)$column->id(), 'dailyTasks' => 'assigned'], $result);
    }

    public function testClearsSetting(): void
    {
        [$project, $board, $column] = $this->context();
        $actorId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);
        $setting = ColumnDailySetting::create(Uuid::uuid4(), $actorId, $column->id(), DailyTasksMode::All);

        $this->settingRepository->expects($this->once())->method('remove')->with($setting);
        $this->settingRepository->expects($this->never())->method('save');

        $result = $this->handler($column, $board, $member, $setting)
            ->__invoke(new SetColumnDailySettingCommand((string)$column->id(), null, (string)$actorId));

        self::assertSame(['columnId' => (string)$column->id(), 'dailyTasks' => null], $result);
    }

    public function testClearingWithoutSettingDoesNothing(): void
    {
        [$project, $board, $column] = $this->context();
        $actorId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);

        $this->settingRepository->expects($this->never())->method('save');
        $this->settingRepository->expects($this->never())->method('remove');

        $result = $this->handler($column, $board, $member)
            ->__invoke(new SetColumnDailySettingCommand((string)$column->id(), null, (string)$actorId));

        self::assertSame(['columnId' => (string)$column->id(), 'dailyTasks' => null], $result);
    }

    public function testThrowsWhenColumnMissing(): void
    {
        $this->expectException(ColumnNotFoundException::class);

        $this->handler(null, null, null)
            ->__invoke(new SetColumnDailySettingCommand((string)Uuid::uuid4(), 'all', (string)Uuid::uuid4()));
    }

    public function testThrowsWhenBoardMissing(): void
    {
        [, , $column] = $this->context();

        $this->expectException(\LogicException::class);

        $this->handler($column, null, null)
            ->__invoke(new SetColumnDailySettingCommand((string)$column->id(), 'all', (string)Uuid::uuid4()));
    }

    public function testThrowsWhenActorIsNotMember(): void
    {
        [, $board, $column] = $this->context();

        $this->settingRepository->expects($this->never())->method('save');

        $this->expectException(ProjectForbiddenException::class);

        $this->handler($column, $board, null)
            ->__invoke(new SetColumnDailySettingCommand((string)$column->id(), 'all', (string)Uuid::uuid4()));
    }

    public function testRejectsStickerColumn(): void
    {
        [$project, $board, $column] = $this->context(ColumnKind::Sticker);
        $actorId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);

        $this->settingRepository->expects($this->never())->method('save');

        $this->expectException(CardKindMismatchException::class);

        $this->handler($column, $board, $member)
            ->__invoke(new SetColumnDailySettingCommand((string)$column->id(), 'all', (string)$actorId));
    }
}
