<?php

declare(strict_types=1);

namespace App\Daily\Application\MessageHandler;

use App\Board\Domain\Entity\Board;
use App\Board\Domain\Entity\Card;
use App\Board\Domain\Entity\Column;
use App\Board\Domain\Enum\ColumnKind;
use App\Board\Domain\Enum\DailyTasksMode;
use App\Board\Domain\Enum\OccurrenceState;
use App\Board\Domain\Repository\BoardRepository;
use App\Board\Domain\Repository\CardOccurrenceRepository;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\ColumnDailySettingRepository;
use App\Board\Domain\Repository\ColumnRepository;
use App\Board\Domain\Service\OccurrenceCalculator;
use App\Daily\Application\Dto\DailyCardEntry;
use App\Daily\Application\Dto\DailyPage;
use App\Daily\Application\Message\Query\GetDailyQuery;
use App\Daily\Application\Service\DailyCardView;
use App\Project\Application\Service\MembershipGuard;
use App\Project\Domain\Entity\Project;
use App\Project\Domain\Repository\ProjectRepository;
use App\Shared\Domain\ValueObject\TimeZone;
use App\User\Domain\Repository\UserRepository;
use App\UserEvent\Application\Service\UserEventView;
use App\UserEvent\Domain\Entity\UserEvent;
use App\UserEvent\Domain\Repository\UserEventRepository;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class GetDailyQueryHandler
{
    private const int EVENT_LIMIT = 50;

    public function __construct(
        private ProjectRepository $projectRepository,
        private BoardRepository $boardRepository,
        private ColumnRepository $columnRepository,
        private CardRepository $cardRepository,
        private CardOccurrenceRepository $occurrenceRepository,
        private ColumnDailySettingRepository $dailySettingRepository,
        private UserEventRepository $userEventRepository,
        private OccurrenceCalculator $calculator,
        private MembershipGuard $guard,
        private UserRepository $userRepository,
    ) {
    }

    public function __invoke(GetDailyQuery $query): DailyPage
    {
        $actorId = Uuid::fromString($query->actorId);
        $today = new \DateTimeImmutable();
        $settings = $this->settings($actorId);
        $projects = array_values(
            array_filter(
                $this->projects($actorId),
                static fn(Project $project): bool => !$project->isArchived(),
            )
        );

        $boards = $this->boardRepository->findByProjects(
            array_map(static fn(Project $project): UuidInterface => $project->id(), $projects),
        );
        $columnsByBoard = $this->columnRepository->findByBoards(
            array_map(static fn(Board $board): UuidInterface => $board->id(), array_values($boards)),
        );

        $fullColumnIds = [];
        $recurringColumnIds = [];
        foreach ($columnsByBoard as $columns) {
            foreach ($columns as $column) {
                if ($column->kind() === ColumnKind::Sticker || isset($settings[(string)$column->id()])) {
                    $fullColumnIds[] = $column->id();
                } else {
                    $recurringColumnIds[] = $column->id();
                }
            }
        }
        $cardsByColumn = $this->loadCards($fullColumnIds, $recurringColumnIds);

        /** @var list<array{Project, Column, Card}> $tasks */
        $tasks = [];
        /** @var list<array{Project, Column, Card}> $recurring */
        $recurring = [];
        /** @var list<DailyCardEntry> $stickers */
        $stickers = [];

        foreach ($projects as $project) {
            $board = $boards[(string)$project->id()] ?? null;
            if ($board === null) {
                throw new \LogicException('Board must exist for every project');
            }
            foreach ($columnsByBoard[(string)$board->id()] ?? [] as $column) {
                $mode = $settings[(string)$column->id()] ?? null;
                $isStickerColumn = $column->kind() === ColumnKind::Sticker;
                foreach ($cardsByColumn[(string)$column->id()] ?? [] as $card) {
                    if ($isStickerColumn) {
                        $stickers[] = DailyCardView::entry($project, $column, $card);
                        continue;
                    }
                    if ($mode !== null && ($mode === DailyTasksMode::All || $this->assignedTo($card, $actorId))) {
                        $tasks[] = [$project, $column, $card];
                    }
                    if ($card->recurrence() !== null) {
                        $recurring[] = [$project, $column, $card];
                    }
                }
            }
        }

        $occurrences = $this->occurrences(
            $recurring,
            $today,
            TimeZone::fromString($this->userRepository->findById($actorId)?->timezone()),
        );

        return new DailyPage(
            date: $today->format('Y-m-d'),
            events: $this->events($actorId),
            tasks: array_map(
                static fn(array $row): DailyCardEntry => DailyCardView::entry(
                    $row[0],
                    $row[1],
                    $row[2],
                    $occurrences[(string)$row[2]->id()] ?? null,
                ),
                $tasks,
            ),
            recurrentTasks: array_map(
                static fn(array $row): DailyCardEntry => DailyCardView::entry(
                    $row[0],
                    $row[1],
                    $row[2],
                    $occurrences[(string)$row[2]->id()],
                ),
                array_values(
                    array_filter(
                        $recurring,
                        static fn(array $row): bool => $occurrences[(string)$row[2]->id()]['state'] === OccurrenceState::Pending->value,
                    )
                ),
            ),
            stickers: $stickers,
        );
    }

    /**
     * @return list<Project>
     */
    private function projects(UuidInterface $actorId): array
    {
        return $this->guard->isGlobalAdmin($actorId)
            ? $this->projectRepository->findAll()
            : $this->projectRepository->findByMember($actorId);
    }

    /**
     * @return array<string, DailyTasksMode>
     */
    private function settings(UuidInterface $actorId): array
    {
        $settings = [];
        foreach ($this->dailySettingRepository->findByUser($actorId) as $setting) {
            $settings[(string)$setting->columnId()] = $setting->mode();
        }

        return $settings;
    }

    /**
     * Flagged and sticker columns load every active card; other task columns
     * only need their recurring cards.
     *
     * @param list<UuidInterface> $fullColumnIds
     * @param list<UuidInterface> $recurringColumnIds
     *
     * @return array<string, list<Card>> keyed by column id
     */
    private function loadCards(array $fullColumnIds, array $recurringColumnIds): array
    {
        $cardsByColumn = [];
        foreach ($this->cardRepository->findActiveByColumns($fullColumnIds) as $card) {
            $cardsByColumn[(string)$card->columnId()][] = $card;
        }
        foreach ($this->cardRepository->findActiveByColumns($recurringColumnIds, true) as $card) {
            $cardsByColumn[(string)$card->columnId()][] = $card;
        }

        return $cardsByColumn;
    }

    private function assignedTo(Card $card, UuidInterface $actorId): bool
    {
        if ($card->executorId()?->equals($actorId)) {
            return true;
        }
        foreach ($card->assignees() as $user) {
            if ($user->id()->equals($actorId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array{Project, Column, Card}> $rows
     *
     * @return array<string, array{period: string, state: string, time: string, timezone: string}>
     */
    private function occurrences(array $rows, \DateTimeImmutable $today, TimeZone $viewerTimezone): array
    {
        if ($rows === []) {
            return [];
        }
        $completed = $this->occurrenceRepository->findCompletedPeriodsByCards(
            array_map(static fn(array $row): UuidInterface => $row[2]->id(), $rows),
        );

        $occurrences = [];
        foreach ($rows as $row) {
            $card = $row[2];
            $rule = $card->recurrence();
            if ($rule === null) {
                continue;
            }
            $projectTimezone = $row[0]->timezone();
            $occurrences[(string)$card->id()] = [
                'period' => $this->calculator->currentPeriod($rule, $today, $projectTimezone),
                'state' => $this->calculator->state($rule, $completed[(string)$card->id()] ?? [], $today, $projectTimezone)->value,
                'time' => $rule->anchorTimeZone($projectTimezone)
                    ->translateTime($rule->time(), $viewerTimezone, $today->format('Y-m-d')),
                'timezone' => $viewerTimezone->name(),
            ];
        }

        return $occurrences;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function events(UuidInterface $actorId): array
    {
        $events = $this->userEventRepository->findPageForUser($actorId, null, self::EVENT_LIMIT, null, true);

        return array_map(
            static fn(UserEvent $event): array => UserEventView::item($event),
            array_slice($events, 0, self::EVENT_LIMIT),
        );
    }
}
