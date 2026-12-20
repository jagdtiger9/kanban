<?php

declare(strict_types=1);

namespace App\Daily\Application\MessageHandler;

use App\Board\Domain\Entity\Board;
use App\Board\Domain\Entity\Card;
use App\Board\Domain\Entity\Column;
use App\Board\Domain\Enum\ColumnKind;
use App\Board\Domain\Repository\BoardRepository;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\ColumnRepository;
use App\Daily\Application\Dto\MyCardEntry;
use App\Daily\Application\Dto\MyCardsPage;
use App\Daily\Application\Message\Query\GetMyCardsQuery;
use App\Daily\Application\Service\DailyCardView;
use App\Project\Application\Service\MembershipGuard;
use App\Project\Domain\Entity\Project;
use App\Project\Domain\Repository\ProjectRepository;
use App\Shared\Domain\ValueObject\TimeZone;
use App\User\Domain\Repository\UserRepository;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class GetMyCardsQueryHandler
{
    private const int WEEK_DAYS = 7;
    private const int ARCHIVED_LIMIT = 100;

    /** Which roles each active slice keeps. */
    private const array VIEW_ROLES = [
        'active' => ['executor', 'assignee', 'creator'],
        'assigned' => ['executor', 'assignee'],
        'executor' => ['executor'],
        'assignee' => ['assignee'],
        'created' => ['creator'],
    ];

    public function __construct(
        private ProjectRepository $projectRepository,
        private BoardRepository $boardRepository,
        private ColumnRepository $columnRepository,
        private CardRepository $cardRepository,
        private MembershipGuard $guard,
        private UserRepository $userRepository,
    ) {
    }

    public function __invoke(GetMyCardsQuery $query): MyCardsPage
    {
        $actorId = Uuid::fromString($query->actorId);
        $timezone = TimeZone::fromString($this->userRepository->findById($actorId)?->timezone());
        $today = (new \DateTimeImmutable('now', $timezone->dateTimeZone()))->format('Y-m-d');
        $columns = $this->taskColumns($actorId);
        $columnIds = array_map(static fn(array $pair): UuidInterface => $pair[1]->id(), array_values($columns));

        if ($query->view === 'drafts' || $query->view === 'archived') {
            $cards = $query->view === 'drafts'
                ? $this->cardRepository->findDraftsByCreator($actorId)
                : $this->cardRepository->findArchivedInvolving($actorId, $columnIds, self::ARCHIVED_LIMIT);
            $entries = [];
            foreach ($cards as $card) {
                // a draft may sit on a board the actor no longer sees
                if (($query->view === 'archived' || !$card->isArchived()) && isset($columns[(string)$card->columnId()])) {
                    $entries[] = [$card, $this->entry($card, $columns, $actorId)];
                }
            }
            usort(
                $entries,
                static fn(array $a, array $b): int => ($b[0]->archivedAt() ?? $b[0]->updatedAt()) <=> ($a[0]->archivedAt() ?? $a[0]->updatedAt()),
            );

            return new MyCardsPage(
                date: $today,
                view: $query->view,
                cards: array_map(static fn(array $pair): MyCardEntry => $pair[1], $entries),
            );
        }

        $wanted = self::VIEW_ROLES[$query->view] ?? self::VIEW_ROLES['active'];
        $weekEnd = (new \DateTimeImmutable($today))->modify('+' . self::WEEK_DAYS . ' days')->format('Y-m-d');
        $groups = ['overdue' => [], 'today' => [], 'week' => [], 'later' => [], 'noDue' => []];
        foreach ($this->cardRepository->findActiveByColumns($columnIds) as $card) {
            $entry = $this->entry($card, $columns, $actorId);
            if (array_intersect($entry->roles, $wanted) === []) {
                continue;
            }
            $due = $entry->card->dueDate;
            $group = match (true) {
                $due === null => 'noDue',
                $due < $today => 'overdue',
                $due === $today => 'today',
                $due <= $weekEnd => 'week',
                default => 'later',
            };
            $groups[$group][] = $entry;
        }

        return new MyCardsPage(
            date: $today,
            view: $query->view,
            overdue: self::sorted($groups['overdue']),
            today: self::sorted($groups['today']),
            week: self::sorted($groups['week']),
            later: self::sorted($groups['later']),
            noDue: self::sorted($groups['noDue']),
        );
    }

    /**
     * Task columns of the actor's active projects; stickers are not assigned work.
     *
     * @return array<string, array{Project, Column}> keyed by column id
     */
    private function taskColumns(UuidInterface $actorId): array
    {
        $projects = array_values(array_filter(
            $this->guard->isGlobalAdmin($actorId)
                ? $this->projectRepository->findAll()
                : $this->projectRepository->findByMember($actorId),
            static fn(Project $project): bool => !$project->isArchived(),
        ));
        $projectsById = [];
        foreach ($projects as $project) {
            $projectsById[(string)$project->id()] = $project;
        }

        $boards = $this->boardRepository->findByProjects(
            array_map(static fn(Project $project): UuidInterface => $project->id(), $projects),
        );
        $projectByBoard = [];
        foreach ($boards as $projectId => $board) {
            $projectByBoard[(string)$board->id()] = $projectsById[$projectId];
        }

        $columns = [];
        $columnsByBoard = $this->columnRepository->findByBoards(
            array_map(static fn(Board $board): UuidInterface => $board->id(), array_values($boards)),
        );
        foreach ($columnsByBoard as $boardId => $boardColumns) {
            foreach ($boardColumns as $column) {
                if ($column->kind() === ColumnKind::Task) {
                    $columns[(string)$column->id()] = [$projectByBoard[$boardId], $column];
                }
            }
        }

        return $columns;
    }

    /**
     * @param array<string, array{Project, Column}> $columns
     */
    private function entry(Card $card, array $columns, UuidInterface $actorId): MyCardEntry
    {
        [$project, $column] = $columns[(string)$card->columnId()];
        $roles = [];
        if ($card->executorId()?->equals($actorId)) {
            $roles[] = 'executor';
        }
        foreach ($card->assignees() as $user) {
            if ($user->id()->equals($actorId)) {
                $roles[] = 'assignee';
                break;
            }
        }
        if ($card->creatorId()?->equals($actorId)) {
            $roles[] = 'creator';
        }

        return new MyCardEntry(DailyCardView::entry($project, $column, $card), $roles);
    }

    /**
     * @param list<MyCardEntry> $entries
     *
     * @return list<MyCardEntry>
     */
    private static function sorted(array $entries): array
    {
        usort(
            $entries,
            static fn(MyCardEntry $a, MyCardEntry $b): int => [$a->card->dueDate ?? '', $a->card->cardTitle] <=> [$b->card->dueDate ?? '', $b->card->cardTitle],
        );

        return $entries;
    }
}
