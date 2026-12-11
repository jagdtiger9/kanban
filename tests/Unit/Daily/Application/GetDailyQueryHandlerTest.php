<?php

declare(strict_types=1);

namespace App\Tests\Unit\Daily\Application;

use App\Board\Domain\Entity\Board;
use App\Board\Domain\Entity\Card;
use App\Board\Domain\Entity\Column;
use App\Board\Domain\Entity\ColumnDailySetting;
use App\Board\Domain\Enum\ColumnKind;
use App\Board\Domain\Enum\DailyTasksMode;
use App\Board\Domain\Repository\BoardRepository;
use App\Board\Domain\Repository\CardOccurrenceRepository;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\ColumnDailySettingRepository;
use App\Board\Domain\Repository\ColumnRepository;
use App\Board\Domain\Service\OccurrenceCalculator;
use App\Board\Domain\ValueObject\RecurrenceRule;
use App\Daily\Application\Dto\DailyCardEntry;
use App\Daily\Application\Message\Query\GetDailyQuery;
use App\Daily\Application\MessageHandler\GetDailyQueryHandler;
use App\Project\Application\Service\MembershipGuard;
use App\Project\Domain\Entity\Project;
use App\Project\Domain\Repository\ProjectMemberRepository;
use App\Project\Domain\Repository\ProjectRepository;
use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;
use App\UserEvent\Application\Service\UserEventView;
use App\UserEvent\Domain\Entity\UserEvent;
use App\UserEvent\Domain\Enum\UserEventType;
use App\UserEvent\Domain\Repository\UserEventRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class GetDailyQueryHandlerTest extends TestCase
{
    private ProjectRepository $projectRepository;
    private BoardRepository $boardRepository;
    private ColumnRepository $columnRepository;
    private CardRepository $cardRepository;
    private CardOccurrenceRepository $occurrenceRepository;
    private ColumnDailySettingRepository $dailySettingRepository;
    private UserEventRepository $userEventRepository;
    private ProjectMemberRepository $memberRepository;
    private UserRepository $userRepository;

    protected function setUp(): void
    {
        $this->projectRepository = $this->createMock(ProjectRepository::class);
        $this->boardRepository = $this->createMock(BoardRepository::class);
        $this->columnRepository = $this->createMock(ColumnRepository::class);
        $this->cardRepository = $this->createMock(CardRepository::class);
        $this->occurrenceRepository = $this->createMock(CardOccurrenceRepository::class);
        $this->dailySettingRepository = $this->createMock(ColumnDailySettingRepository::class);
        $this->userEventRepository = $this->createMock(UserEventRepository::class);
        $this->memberRepository = $this->createMock(ProjectMemberRepository::class);
        $this->userRepository = $this->createMock(UserRepository::class);
    }

    /**
     * @param list<Project> $memberProjects
     * @param list<Project>|null $allProjects
     * @param array<string, ?Board> $boardsByProject
     * @param array<string, list<Column>> $columnsByBoard
     * @param array<string, list<Card>> $cardsByColumn
     * @param list<ColumnDailySetting> $settings
     * @param array<string, list<string>> $completedPeriods
     * @param list<UserEvent> $events
     */
    private function handler(
        array $memberProjects,
        ?array $allProjects = null,
        array $boardsByProject = [],
        array $columnsByBoard = [],
        array $cardsByColumn = [],
        array $settings = [],
        array $completedPeriods = [],
        array $events = [],
        ?User $viewer = null,
        ?\Closure $eventsCallback = null,
    ): GetDailyQueryHandler {
        $this->projectRepository->method('findByMember')->willReturnCallback(
            static fn(): array => $memberProjects,
        );
        $this->projectRepository->method('findAll')->willReturnCallback(
            static fn(): array => $allProjects ?? $memberProjects,
        );
        $this->userRepository->method('findById')->willReturn($viewer);
        $this->boardRepository->method('findByProjects')->willReturnCallback(
            static function (array $projectIds) use ($boardsByProject): array {
                $result = [];
                foreach ($projectIds as $projectId) {
                    $board = $boardsByProject[(string) $projectId] ?? null;
                    if ($board !== null) {
                        $result[(string) $projectId] = $board;
                    }
                }

                return $result;
            },
        );
        $this->columnRepository->method('findByBoards')->willReturnCallback(
            static function (array $boardIds) use ($columnsByBoard): array {
                $result = [];
                foreach ($boardIds as $boardId) {
                    $result[(string) $boardId] = $columnsByBoard[(string) $boardId] ?? [];
                }

                return $result;
            },
        );
        $this->cardRepository->method('findActiveByColumns')->willReturnCallback(
            static function (array $columnIds, bool $recurringOnly = false) use ($cardsByColumn): array {
                $result = [];
                foreach ($columnIds as $columnId) {
                    foreach ($cardsByColumn[(string) $columnId] ?? [] as $card) {
                        if ($card->isArchived() || $card->completedAt() !== null) {
                            continue;
                        }
                        if ($recurringOnly && $card->recurrence() === null) {
                            continue;
                        }
                        $result[] = $card;
                    }
                }

                return $result;
            },
        );
        $this->dailySettingRepository->method('findByUser')->willReturnCallback(
            static fn(): array => $settings,
        );
        $this->occurrenceRepository->method('findCompletedPeriodsByCards')->willReturnCallback(
            static fn(): array => $completedPeriods,
        );
        $this->userEventRepository->method('findPageForUser')->willReturnCallback(
            $eventsCallback ?? static fn(): array => $events,
        );

        return new GetDailyQueryHandler(
            $this->projectRepository,
            $this->boardRepository,
            $this->columnRepository,
            $this->cardRepository,
            $this->occurrenceRepository,
            $this->dailySettingRepository,
            $this->userEventRepository,
            new OccurrenceCalculator(),
            new MembershipGuard($this->memberRepository, $this->userRepository),
            $this->userRepository,
        );
    }

    /**
     * @param list<DailyCardEntry> $entries
     *
     * @return list<string>
     */
    private static function cardIds(array $entries): array
    {
        return array_map(static fn(DailyCardEntry $entry): string => $entry->cardId, $entries);
    }

    public function testAggregatesOnlyActiveCardsFromFlaggedTaskColumns(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $actorId = Uuid::uuid4();
        $todo = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);
        $done = Column::create(Uuid::uuid4(), $board->id(), 'Done', 1);
        $stickerColumn = Column::create(Uuid::uuid4(), $board->id(), 'Stickers', 2, ColumnKind::Sticker);

        $active = Card::create(Uuid::uuid4(), $todo->id(), $actorId, 'Active', '', 0);
        $completed = Card::create(Uuid::uuid4(), $todo->id(), $actorId, 'Completed', '', 1);
        $completed->complete();
        $archived = Card::create(Uuid::uuid4(), $todo->id(), $actorId, 'Archived', '', 2);
        $archived->archive();
        $unflagged = Card::create(Uuid::uuid4(), $done->id(), $actorId, 'Unflagged', '', 0);
        $sticker = Card::create(Uuid::uuid4(), $stickerColumn->id(), $actorId, 'Sticker', '', 0);
        $archivedSticker = Card::create(Uuid::uuid4(), $stickerColumn->id(), $actorId, 'Archived sticker', '', 1);
        $archivedSticker->archive();

        $page = $this->handler(
            memberProjects: [$project],
            boardsByProject: [(string) $project->id() => $board],
            columnsByBoard: [(string) $board->id() => [$todo, $done, $stickerColumn]],
            cardsByColumn: [
                (string) $todo->id() => [$active, $completed, $archived],
                (string) $done->id() => [$unflagged],
                (string) $stickerColumn->id() => [$sticker, $archivedSticker],
            ],
            settings: [
                ColumnDailySetting::create(Uuid::uuid4(), $actorId, $todo->id(), DailyTasksMode::All),
                ColumnDailySetting::create(Uuid::uuid4(), $actorId, $stickerColumn->id(), DailyTasksMode::All),
            ],
        )->__invoke(new GetDailyQuery((string) $actorId));

        self::assertSame([(string) $active->id()], self::cardIds($page->tasks));
        self::assertSame([], $page->recurrentTasks);
        self::assertSame([(string) $sticker->id()], self::cardIds($page->stickers));
        self::assertSame([], $page->events);
        self::assertSame((new \DateTimeImmutable())->format('Y-m-d'), $page->date);
    }

    public function testAssignedModeIncludesExecutorAndAssigneesOnly(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $actorId = Uuid::uuid4();
        $column = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);
        $actor = User::create($actorId, 'actor@example.com', 'hash', 'Actor');
        $other = User::create(Uuid::uuid4(), 'other@example.com', 'hash', 'Other');

        $executorCard = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'Executor', '', 0);
        $executorCard->assignExecutor($actor);
        $assigneeCard = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'Assignee', '', 1);
        $assigneeCard->assign($actor);
        $foreignCard = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'Foreign', '', 2);
        $foreignCard->assign($other);
        $plainCard = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'Plain', '', 3);

        $page = $this->handler(
            memberProjects: [$project],
            boardsByProject: [(string) $project->id() => $board],
            columnsByBoard: [(string) $board->id() => [$column]],
            cardsByColumn: [(string) $column->id() => [$executorCard, $assigneeCard, $foreignCard, $plainCard]],
            settings: [ColumnDailySetting::create(Uuid::uuid4(), $actorId, $column->id(), DailyTasksMode::Assigned)],
        )->__invoke(new GetDailyQuery((string) $actorId));

        self::assertSame(
            [(string) $executorCard->id(), (string) $assigneeCard->id()],
            self::cardIds($page->tasks),
        );
    }

    public function testRecurrentGroupContainsOnlyPendingOccurrences(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $actorId = Uuid::uuid4();
        $column = Column::create(Uuid::uuid4(), $board->id(), 'Recurring', 0);
        $today = (new \DateTimeImmutable())->format('Y-m-d');
        $rule = RecurrenceRule::weekly([1, 2, 3, 4, 5, 6, 7]);

        $pending = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'Pending', '', 0);
        $pending->changeRecurrence($rule);
        $done = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'Done', '', 1);
        $done->changeRecurrence($rule);

        $page = $this->handler(
            memberProjects: [$project],
            boardsByProject: [(string) $project->id() => $board],
            columnsByBoard: [(string) $board->id() => [$column]],
            cardsByColumn: [(string) $column->id() => [$pending, $done]],
            completedPeriods: [(string) $done->id() => [$today]],
        )->__invoke(new GetDailyQuery((string) $actorId));

        self::assertSame([], self::cardIds($page->tasks));
        self::assertSame([(string) $pending->id()], self::cardIds($page->recurrentTasks));
        self::assertSame($today, $page->recurrentTasks[0]->occurrencePeriod);
        self::assertSame('pending', $page->recurrentTasks[0]->occurrenceState);
        self::assertSame('00:00', $page->recurrentTasks[0]->occurrenceTime);
    }

    public function testFlaggedRecurringCardCarriesOccurrenceInTasks(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $actorId = Uuid::uuid4();
        $column = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);
        $card = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'Recurring', '', 0);
        $card->changeRecurrence(RecurrenceRule::weekly([1, 2, 3, 4, 5, 6, 7]));

        $page = $this->handler(
            memberProjects: [$project],
            boardsByProject: [(string) $project->id() => $board],
            columnsByBoard: [(string) $board->id() => [$column]],
            cardsByColumn: [(string) $column->id() => [$card]],
            settings: [ColumnDailySetting::create(Uuid::uuid4(), $actorId, $column->id(), DailyTasksMode::All)],
        )->__invoke(new GetDailyQuery((string) $actorId));

        self::assertSame([(string) $card->id()], self::cardIds($page->tasks));
        self::assertSame('pending', $page->tasks[0]->occurrenceState);
        self::assertSame('00:00', $page->tasks[0]->occurrenceTime);
        self::assertSame([(string) $card->id()], self::cardIds($page->recurrentTasks));
    }

    public function testOccurrenceTimeIsTranslatedToViewerTimezone(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $project->changeTimezone('Asia/Tokyo');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $actorId = Uuid::uuid4();
        $column = Column::create(Uuid::uuid4(), $board->id(), 'Recurring', 0);
        $card = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'Recurring', '', 0);
        $card->changeRecurrence(RecurrenceRule::weekly([1, 2, 3, 4, 5, 6, 7], '18:30'));

        $viewer = User::create($actorId, 'actor@example.com', 'hash', 'Actor');
        $viewer->changeNotificationSettings('Asia/Singapore', null, null, null);

        $page = $this->handler(
            memberProjects: [$project],
            boardsByProject: [(string) $project->id() => $board],
            columnsByBoard: [(string) $board->id() => [$column]],
            cardsByColumn: [(string) $column->id() => [$card]],
            viewer: $viewer,
        )->__invoke(new GetDailyQuery((string) $actorId));

        self::assertSame('17:30', $page->recurrentTasks[0]->occurrenceTime);
    }

    public function testGlobalAdminAggregatesAllProjects(): void
    {
        $actorId = Uuid::uuid4();
        $viewer = User::create($actorId, 'admin@example.com', 'hash', 'Admin');
        $viewer->promoteToGlobalAdmin();

        $mine = Project::create(Uuid::uuid4(), 'Mine');
        $mineBoard = Board::create(Uuid::uuid4(), $mine->id(), 'Mine');
        $mineColumn = Column::create(Uuid::uuid4(), $mineBoard->id(), 'To Do', 0);
        $mineCard = Card::create(Uuid::uuid4(), $mineColumn->id(), $actorId, 'Mine card', '', 0);

        $foreign = Project::create(Uuid::uuid4(), 'Foreign');
        $foreignBoard = Board::create(Uuid::uuid4(), $foreign->id(), 'Foreign');
        $foreignColumn = Column::create(Uuid::uuid4(), $foreignBoard->id(), 'To Do', 0);
        $foreignCard = Card::create(Uuid::uuid4(), $foreignColumn->id(), Uuid::uuid4(), 'Foreign card', '', 0);

        $page = $this->handler(
            memberProjects: [$mine],
            allProjects: [$mine, $foreign],
            boardsByProject: [
                (string) $mine->id() => $mineBoard,
                (string) $foreign->id() => $foreignBoard,
            ],
            columnsByBoard: [
                (string) $mineBoard->id() => [$mineColumn],
                (string) $foreignBoard->id() => [$foreignColumn],
            ],
            cardsByColumn: [
                (string) $mineColumn->id() => [$mineCard],
                (string) $foreignColumn->id() => [$foreignCard],
            ],
            settings: [
                ColumnDailySetting::create(Uuid::uuid4(), $actorId, $mineColumn->id(), DailyTasksMode::All),
                ColumnDailySetting::create(Uuid::uuid4(), $actorId, $foreignColumn->id(), DailyTasksMode::All),
            ],
            viewer: $viewer,
        )->__invoke(new GetDailyQuery((string) $actorId));

        self::assertSame(
            [(string) $mineCard->id(), (string) $foreignCard->id()],
            self::cardIds($page->tasks),
        );
    }

    public function testArchivedProjectsAreSkipped(): void
    {
        $actorId = Uuid::uuid4();
        $project = Project::create(Uuid::uuid4(), 'Archived');
        $project->archive($actorId);
        $board = Board::create(Uuid::uuid4(), $project->id(), 'Archived');
        $column = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);
        $card = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'Card', '', 0);

        $page = $this->handler(
            memberProjects: [$project],
            boardsByProject: [(string) $project->id() => $board],
            columnsByBoard: [(string) $board->id() => [$column]],
            cardsByColumn: [(string) $column->id() => [$card]],
            settings: [ColumnDailySetting::create(Uuid::uuid4(), $actorId, $column->id(), DailyTasksMode::All)],
        )->__invoke(new GetDailyQuery((string) $actorId));

        self::assertSame([], $page->tasks);
        self::assertSame([], $page->recurrentTasks);
        self::assertSame([], $page->stickers);
    }

    public function testEventsComeFromTheUnseenFeed(): void
    {
        $actorId = Uuid::uuid4();
        $event = UserEvent::record(
            Uuid::uuid4(),
            $actorId,
            UserEventType::CardCreated,
            Uuid::uuid4(),
            new \DateTimeImmutable('2026-12-02 10:00:00'),
            ['projectName' => 'P', 'cardTitle' => 'T'],
            Uuid::uuid4(),
            Uuid::uuid4(),
            Uuid::uuid4(),
        );

        $page = $this->handler(
            memberProjects: [],
            eventsCallback: static function (
                UuidInterface $userId,
                ?object $cursor,
                int $limit,
                ?object $projectId,
                bool $unseenOnly,
            ) use ($actorId, $event): array {
                self::assertTrue($userId->equals($actorId));
                self::assertNull($cursor);
                self::assertSame(50, $limit);
                self::assertNull($projectId);
                self::assertTrue($unseenOnly);

                return [$event];
            },
        )->__invoke(new GetDailyQuery((string) $actorId));

        self::assertSame([UserEventView::item($event)], $page->events);
    }
}
