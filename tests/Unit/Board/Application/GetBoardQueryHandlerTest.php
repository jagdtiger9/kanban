<?php

declare(strict_types=1);

namespace App\Tests\Unit\Board\Application;

use Aljerom\SymfonyBoilerplate\CQRS\CommandBus;
use App\Board\Application\Message\Command\PinProjectBaselineCommand;
use App\Board\Application\Message\Query\GetBoardQuery;
use App\Board\Application\MessageHandler\GetBoardQueryHandler;
use App\Board\Domain\Entity\Board;
use App\Board\Domain\Entity\Card;
use App\Board\Domain\Entity\Column;
use App\Board\Domain\Entity\ColumnDailySetting;
use App\Board\Domain\Entity\Label;
use App\Board\Domain\Entity\ProjectView;
use App\Board\Domain\Enum\DailyTasksMode;
use App\Board\Domain\Enum\RecurrenceTimeMode;
use App\Board\Domain\Repository\BoardRepository;
use App\Board\Domain\Repository\CardActivityRepository;
use App\Board\Domain\Repository\CardOccurrenceRepository;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\ColumnDailySettingRepository;
use App\Board\Domain\Repository\ColumnRepository;
use App\Board\Domain\Repository\LabelRepository;
use App\Board\Domain\Repository\ProjectViewRepository;
use App\Board\Domain\Service\OccurrenceCalculator;
use App\Board\Domain\ValueObject\RecurrenceRule;
use App\Project\Application\Service\MembershipGuard;
use App\Project\Domain\Entity\Project;
use App\Project\Domain\Entity\ProjectMember;
use App\Project\Domain\Enum\MemberRole;
use App\Project\Domain\Exception\ProjectForbiddenException;
use App\Project\Domain\Exception\ProjectNotFoundException;
use App\Project\Domain\Repository\ProjectMemberRepository;
use App\Project\Domain\Repository\ProjectRepository;
use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class GetBoardQueryHandlerTest extends TestCase
{
    private ProjectRepository $projectRepository;
    private BoardRepository $boardRepository;
    private ColumnRepository $columnRepository;
    private CardRepository $cardRepository;
    private LabelRepository $labelRepository;
    private ProjectViewRepository $projectViewRepository;
    private CardActivityRepository $cardActivityRepository;
    private CardOccurrenceRepository $occurrenceRepository;
    private ColumnDailySettingRepository $dailySettingRepository;
    private ProjectMemberRepository $memberRepository;
    private UserRepository $userRepository;
    private CommandBus $commandBus;

    protected function setUp(): void
    {
        $this->projectRepository = $this->createMock(ProjectRepository::class);
        $this->boardRepository = $this->createMock(BoardRepository::class);
        $this->columnRepository = $this->createMock(ColumnRepository::class);
        $this->cardRepository = $this->createMock(CardRepository::class);
        $this->labelRepository = $this->createMock(LabelRepository::class);
        $this->projectViewRepository = $this->createMock(ProjectViewRepository::class);
        $this->cardActivityRepository = $this->createMock(CardActivityRepository::class);
        $this->occurrenceRepository = $this->createMock(CardOccurrenceRepository::class);
        $this->dailySettingRepository = $this->createMock(ColumnDailySettingRepository::class);
        $this->memberRepository = $this->createMock(ProjectMemberRepository::class);
        $this->userRepository = $this->createMock(UserRepository::class);
        $this->commandBus = $this->createMock(CommandBus::class);
    }

    /**
     * @param list<Column> $columns
     * @param array<string, list<Card>> $cardsByColumn
     * @param list<Label> $labels
     */
    private function handler(
        ?Project $project,
        ?Board $board,
        ?ProjectMember $actorMembership,
        array $columns,
        array $cardsByColumn,
        array $labels,
        ?ProjectView $baseline = null,
        ?\Closure $countUnseen = null,
        ?\Closure $completedPeriods = null,
        ?\Closure $dailySettings = null,
    ): GetBoardQueryHandler {
        $this->projectRepository->method('findById')->willReturn($project);
        $this->boardRepository->method('findByProject')->willReturn($board);
        $this->memberRepository->method('findByProjectAndUser')->willReturn($actorMembership);
        $this->columnRepository->method('findByBoard')->willReturn($columns);
        $this->cardRepository->method('findByColumn')->willReturnCallback(
            static fn(UuidInterface $columnId): array => $cardsByColumn[(string) $columnId] ?? [],
        );
        $this->labelRepository->method('findByBoard')->willReturn($labels);
        $this->projectViewRepository->method('findByUserAndProject')->willReturn($baseline);
        $this->commandBus->method('dispatch')->willReturnCallback(
            static fn(PinProjectBaselineCommand $command): ProjectView => ProjectView::create(
                Uuid::uuid4(),
                Uuid::fromString($command->actorId),
                Uuid::fromString($command->projectId),
            ),
        );
        $this->cardActivityRepository->method('countUnseenByBoard')->willReturnCallback(
            $countUnseen ?? static fn(): array => [],
        );
        $this->occurrenceRepository->method('findCompletedPeriodsByCards')->willReturnCallback(
            $completedPeriods ?? static fn(): array => [],
        );
        $this->dailySettingRepository->method('findByUser')->willReturnCallback(
            $dailySettings ?? static fn(): array => [],
        );

        return new GetBoardQueryHandler(
            $this->projectRepository,
            $this->boardRepository,
            $this->columnRepository,
            $this->cardRepository,
            $this->labelRepository,
            $this->projectViewRepository,
            $this->cardActivityRepository,
            $this->occurrenceRepository,
            $this->dailySettingRepository,
            new OccurrenceCalculator(),
            new MembershipGuard($this->memberRepository, $this->userRepository),
            $this->commandBus,
            $this->userRepository,
        );
    }

    public function testReturnsBoardIdColumnsAndLabels(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $actorId = Uuid::uuid4();
        $admin = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Admin);
        $columns = [
            Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0),
            Column::create(Uuid::uuid4(), $board->id(), 'Done', 1),
        ];
        $labels = [Label::create(Uuid::uuid4(), $board->id(), 'Bug', '#ff0000')];

        $result = $this->handler($project, $board, $admin, $columns, [], $labels)
            ->__invoke(new GetBoardQuery((string) $project->id(), (string) $actorId));

        self::assertTrue($result['boardId']->equals($board->id()));
        self::assertSame($columns, $result['columns']);
        self::assertSame([], $result['cards']);
        self::assertSame($labels, $result['labels']);
        self::assertSame([], $result['unseenCounts']);
        self::assertSame([], $result['occurrences']);
        self::assertSame([], $result['dailySettings']);
    }

    public function testReturnsViewerDailySettings(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $actorId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);
        $column = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);
        $setting = ColumnDailySetting::create(Uuid::uuid4(), $actorId, $column->id(), DailyTasksMode::Assigned);

        $result = $this->handler(
            $project,
            $board,
            $member,
            [$column],
            [],
            [],
            dailySettings: static fn(): array => [$setting],
        )->__invoke(new GetBoardQuery((string) $project->id(), (string) $actorId));

        self::assertSame([(string) $column->id() => 'assigned'], $result['dailySettings']);
    }

    public function testPinsBaselineAndReturnsUnseenCountsOnFirstLoad(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $actorId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);
        $column = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);
        $card = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'A', '', 0);

        $pinned = ProjectView::create(Uuid::uuid4(), $actorId, $project->id());
        $this->commandBus->expects($this->once())->method('dispatch')
            ->with($this->callback(
                static fn(PinProjectBaselineCommand $command): bool => $command->projectId === (string) $project->id()
                    && $command->actorId === (string) $actorId,
            ))
            ->willReturn($pinned);

        $baselineSeen = null;
        $result = $this->handler(
            $project,
            $board,
            $member,
            [$column],
            [(string) $column->id() => [$card]],
            [],
            null,
            static function (UuidInterface $boardId, UuidInterface $userId, \DateTimeImmutable $baseline) use (&$baselineSeen, $card): array {
                $baselineSeen = $baseline;

                return [(string) $card->id() => 2];
            },
        )->__invoke(new GetBoardQuery((string) $project->id(), (string) $actorId));

        self::assertSame($pinned->firstSeenAt(), $baselineSeen);
        self::assertSame([(string) $card->id() => 2], $result['unseenCounts']);
    }

    public function testReusesExistingBaselineWithoutPinning(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $actorId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);
        $baseline = ProjectView::create(Uuid::uuid4(), $actorId, $project->id());

        $this->projectViewRepository->expects($this->never())->method('save');
        $this->commandBus->expects($this->never())->method('dispatch');

        $baselineSeen = null;
        $this->handler(
            $project,
            $board,
            $member,
            [],
            [],
            [],
            $baseline,
            static function (UuidInterface $boardId, UuidInterface $userId, \DateTimeImmutable $seen) use (&$baselineSeen): array {
                $baselineSeen = $seen;

                return [];
            },
        )->__invoke(new GetBoardQuery((string) $project->id(), (string) $actorId));

        self::assertSame($baseline->firstSeenAt(), $baselineSeen);
    }

    public function testExcludesArchivedCardsByDefault(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $actorId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);
        $first = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);
        $second = Column::create(Uuid::uuid4(), $board->id(), 'Done', 1);

        $active = Card::create(Uuid::uuid4(), $first->id(), $actorId, 'Active', '', 0);
        $archived = Card::create(Uuid::uuid4(), $first->id(), $actorId, 'Archived', '', 1);
        $archived->archive();
        $activeSecond = Card::create(Uuid::uuid4(), $second->id(), $actorId, 'Active 2', '', 0);

        $result = $this->handler(
            $project,
            $board,
            $member,
            [$first, $second],
            [
                (string) $first->id() => [$active, $archived],
                (string) $second->id() => [$activeSecond],
            ],
            [],
        )->__invoke(new GetBoardQuery((string) $project->id(), (string) $actorId));

        self::assertSame([$active, $activeSecond], $result['cards']);
    }

    public function testIncludesArchivedCardsWhenFlagged(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $actorId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);
        $column = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);

        $active = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'Active', '', 0);
        $archived = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'Archived', '', 1);
        $archived->archive();

        $result = $this->handler(
            $project,
            $board,
            $member,
            [$column],
            [(string) $column->id() => [$active, $archived]],
            [],
        )->__invoke(new GetBoardQuery((string) $project->id(), (string) $actorId, true));

        self::assertSame([$active, $archived], $result['cards']);
    }

    public function testShowsOwnDraftsAndHidesOtherMembersDrafts(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $actorId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);
        $column = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);

        $ownDraft = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'Mine', '', 0, null, true);
        $otherDraft = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Other', '', 1, null, true);
        $regular = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Regular', '', 2);

        $result = $this->handler(
            $project,
            $board,
            $member,
            [$column],
            [(string) $column->id() => [$ownDraft, $otherDraft, $regular]],
            [],
        )->__invoke(new GetBoardQuery((string) $project->id(), (string) $actorId));

        self::assertSame([$ownDraft, $regular], $result['cards']);
    }

    public function testComputesOccurrencesForRecurringCardsOnly(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $actorId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);
        $column = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);
        $today = (new \DateTimeImmutable())->format('Y-m-d');

        $completedCard = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'Completed', '', 0);
        $completedCard->changeRecurrence(RecurrenceRule::weekly([1, 2, 3, 4, 5, 6, 7]));
        $completedCard->releaseEvents();
        $pendingCard = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'Pending', '', 1);
        $pendingCard->changeRecurrence(RecurrenceRule::weekly([1, 2, 3, 4, 5, 6, 7]));
        $pendingCard->releaseEvents();
        $plainCard = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'Plain', '', 2);

        $result = $this->handler(
            $project,
            $board,
            $member,
            [$column],
            [(string) $column->id() => [$completedCard, $pendingCard, $plainCard]],
            [],
            null,
            null,
            static fn(): array => [(string) $completedCard->id() => [$today]],
        )->__invoke(new GetBoardQuery((string) $project->id(), (string) $actorId));

        self::assertSame([
            (string) $completedCard->id() => ['state' => 'completed', 'period' => $today, 'time' => '00:00', 'timezone' => 'UTC'],
            (string) $pendingCard->id() => ['state' => 'pending', 'period' => $today, 'time' => '00:00', 'timezone' => 'UTC'],
        ], $result['occurrences']);
    }

    public function testOccurrenceTimesAreTranslatedToViewerTimezone(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $project->changeTimezone('Asia/Tokyo');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $actorId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);
        $column = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);

        $viewer = User::create($actorId, 'actor@example.com', 'hash', 'Actor');
        $viewer->changeNotificationSettings('Asia/Singapore', null, null, null);
        $this->userRepository->method('findById')->willReturn($viewer);

        $projectModeCard = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'Project mode', '', 0);
        $projectModeCard->changeRecurrence(RecurrenceRule::weekly([1, 2, 3, 4, 5, 6, 7], '18:30'));
        $projectModeCard->releaseEvents();
        $userModeCard = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'User mode', '', 1);
        $userModeCard->changeRecurrence(
            RecurrenceRule::weekly([1, 2, 3, 4, 5, 6, 7], '04:30', RecurrenceTimeMode::User)
        );
        $userModeCard->releaseEvents();

        $result = $this->handler(
            $project,
            $board,
            $member,
            [$column],
            [(string) $column->id() => [$projectModeCard, $userModeCard]],
            [],
        )->__invoke(new GetBoardQuery((string) $project->id(), (string) $actorId));

        self::assertSame('17:30', $result['occurrences'][(string) $projectModeCard->id()]['time']);
        self::assertSame('12:30', $result['occurrences'][(string) $userModeCard->id()]['time']);
        self::assertSame('Asia/Singapore', $result['occurrences'][(string) $projectModeCard->id()]['timezone']);
    }

    public function testThrowsWhenProjectMissing(): void
    {
        $this->expectException(ProjectNotFoundException::class);

        $this->handler(null, null, null, [], [], [])
            ->__invoke(new GetBoardQuery((string) Uuid::uuid4(), (string) Uuid::uuid4()));
    }

    public function testThrowsWhenActorIsNotMember(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');

        $this->expectException(ProjectForbiddenException::class);

        $this->handler($project, $board, null, [], [], [])
            ->__invoke(new GetBoardQuery((string) $project->id(), (string) Uuid::uuid4()));
    }
}
