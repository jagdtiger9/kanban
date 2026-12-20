<?php

declare(strict_types=1);

namespace App\Tests\Unit\Daily\Application;

use App\Board\Domain\Entity\Board;
use App\Board\Domain\Entity\Card;
use App\Board\Domain\Entity\Column;
use App\Board\Domain\Enum\ColumnKind;
use App\Board\Domain\Repository\BoardRepository;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\ColumnRepository;
use App\Daily\Application\Dto\MyCardEntry;
use App\Daily\Application\Message\Query\GetMyCardsQuery;
use App\Daily\Application\MessageHandler\GetMyCardsQueryHandler;
use App\Project\Application\Service\MembershipGuard;
use App\Project\Domain\Entity\Project;
use App\Project\Domain\Repository\ProjectMemberRepository;
use App\Project\Domain\Repository\ProjectRepository;
use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class GetMyCardsQueryHandlerTest extends TestCase
{
    private User $actor;
    private Project $project;
    private Board $board;
    private Column $todo;
    private Column $stickers;

    protected function setUp(): void
    {
        $this->actor = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $this->project = Project::create(Uuid::uuid4(), 'Site');
        $this->board = Board::create(Uuid::uuid4(), $this->project->id(), 'Site');
        $this->todo = Column::create(Uuid::uuid4(), $this->board->id(), 'To Do', 0);
        $this->stickers = Column::create(Uuid::uuid4(), $this->board->id(), 'Stickers', 1, ColumnKind::Sticker);
    }

    public function testGroupsMyCardsByDueDate(): void
    {
        $overdue = $this->mine('Overdue', '-2 days');
        $today = $this->mine('Today', 'today');
        $week = $this->mine('Week', '+3 days');
        $later = $this->mine('Later', '+20 days');
        $noDue = $this->mine('No due', null);

        $page = $this->handler([$overdue, $today, $week, $later, $noDue])
            ->__invoke($this->query('active'));

        self::assertSame((new \DateTimeImmutable())->format('Y-m-d'), $page->date);
        self::assertSame(['Overdue'], self::titles($page->overdue));
        self::assertSame(['Today'], self::titles($page->today));
        self::assertSame(['Week'], self::titles($page->week));
        self::assertSame(['Later'], self::titles($page->later));
        self::assertSame(['No due'], self::titles($page->noDue));
        self::assertSame('Site', $page->today[0]->card->projectName);
        self::assertSame('To Do', $page->today[0]->card->columnName);
        self::assertSame(['assignee'], $page->today[0]->roles);
    }

    public function testActiveIncludesCreatedCardsAndAssignedDoesNot(): void
    {
        $created = $this->card('Created', null, $this->actor);
        $assigned = $this->mine('Assigned', null);

        $active = $this->handler([$created, $assigned])->__invoke($this->query('active'));
        $onlyAssigned = $this->handler([$created, $assigned])->__invoke($this->query('assigned'));
        $onlyCreated = $this->handler([$created, $assigned])->__invoke($this->query('created'));

        self::assertSame(['Assigned', 'Created'], self::titles($active->noDue));
        self::assertSame(['creator'], $active->noDue[1]->roles);
        self::assertSame(['Assigned'], self::titles($onlyAssigned->noDue));
        self::assertSame(['Created'], self::titles($onlyCreated->noDue));
    }

    public function testExecutorAndAssigneeSlices(): void
    {
        $executor = $this->card('Executor', null);
        $executor->assignExecutor($this->actor);
        $assignee = $this->mine('Assignee', null);

        self::assertSame(['Executor'], self::titles($this->handler([$executor, $assignee])->__invoke($this->query('executor'))->noDue));
        self::assertSame(['Assignee'], self::titles($this->handler([$executor, $assignee])->__invoke($this->query('assignee'))->noDue));
    }

    public function testDraftsAreAFlatListOfVisibleUnarchivedDrafts(): void
    {
        $draft = Card::create(Uuid::uuid4(), $this->todo->id(), $this->actor->id(), 'Draft', '', 0, null, true);
        $elsewhere = Card::create(Uuid::uuid4(), Uuid::uuid4(), $this->actor->id(), 'Elsewhere', '', 0, null, true);

        $page = $this->handler([], drafts: [$draft, $elsewhere])->__invoke($this->query('drafts'));

        self::assertSame(['Draft'], self::titles($page->cards));
        self::assertSame([], $page->noDue);
    }

    public function testArchivedComesFromTheRepositoryAsAFlatList(): void
    {
        $archived = $this->mine('Archived', null);
        $archived->archive();

        $page = $this->handler([], archived: [$archived])->__invoke($this->query('archived'));

        self::assertSame('archived', $page->view);
        self::assertSame(['Archived'], self::titles($page->cards));
    }

    public function testCountsExecutorAndAssigneeButNotOthers(): void
    {
        $executor = $this->card('Executor', null);
        $executor->assignExecutor($this->actor);
        $assignee = $this->card('Assignee', null);
        $assignee->assign($this->actor);
        $foreign = $this->card('Foreign', null);

        $page = $this->handler([$executor, $assignee, $foreign])
            ->__invoke($this->query('active'));

        self::assertSame(['Assignee', 'Executor'], self::titles($page->noDue));
    }

    public function testSkipsStickerColumns(): void
    {
        $sticker = Card::create(Uuid::uuid4(), $this->stickers->id(), $this->actor->id(), 'Sticker', '', 0);
        $sticker->assign($this->actor);

        $page = $this->handler([$sticker])->__invoke($this->query('active'));

        self::assertSame([], $page->noDue);
    }

    public function testSortsAGroupByDueDateThenTitle(): void
    {
        $b = $this->mine('B', '-1 day');
        $a = $this->mine('A', '-1 day');
        $older = $this->mine('Z older', '-5 days');

        $page = $this->handler([$b, $a, $older])->__invoke($this->query('active'));

        self::assertSame(['Z older', 'A', 'B'], self::titles($page->overdue));
    }

    private function mine(string $title, ?string $due): Card
    {
        $card = $this->card($title, $due);
        $card->assign($this->actor);

        return $card;
    }

    private function card(string $title, ?string $due, ?User $creator = null): Card
    {
        $card = Card::create(Uuid::uuid4(), $this->todo->id(), $creator?->id() ?? Uuid::uuid4(), $title, '', 0);
        if ($due !== null) {
            $card->changeDueDate(new \DateTimeImmutable($due));
        }

        return $card;
    }

    /**
     * @param list<Card> $cards
     * @param list<Card> $drafts
     * @param list<Card> $archived
     */
    private function handler(array $cards, array $drafts = [], array $archived = []): GetMyCardsQueryHandler
    {
        $projects = $this->createStub(ProjectRepository::class);
        $projects->method('findByMember')->willReturn([$this->project]);

        $boards = $this->createStub(BoardRepository::class);
        $boards->method('findByProjects')->willReturn([(string)$this->project->id() => $this->board]);

        $columns = $this->createStub(ColumnRepository::class);
        $columns->method('findByBoards')->willReturn([(string)$this->board->id() => [$this->todo, $this->stickers]]);

        $cardRepository = $this->createStub(CardRepository::class);
        $cardRepository->method('findActiveByColumns')->willReturnCallback(
            static fn(array $columnIds): array => array_values(array_filter(
                $cards,
                static fn(Card $card): bool => in_array(
                    (string)$card->columnId(),
                    array_map('strval', $columnIds),
                    true,
                ),
            )),
        );

        $cardRepository->method('findDraftsByCreator')->willReturn($drafts);
        $cardRepository->method('findArchivedInvolving')->willReturn($archived);

        $users = $this->createStub(UserRepository::class);
        $users->method('findById')->willReturn($this->actor);

        return new GetMyCardsQueryHandler(
            $projects,
            $boards,
            $columns,
            $cardRepository,
            new MembershipGuard($this->createStub(ProjectMemberRepository::class), $users),
            $users,
        );
    }

    /**
     * @param list<MyCardEntry> $entries
     *
     * @return list<string>
     */
    private static function titles(array $entries): array
    {
        return array_map(static fn(MyCardEntry $entry): string => $entry->card->cardTitle, $entries);
    }

    private function query(string $view): GetMyCardsQuery
    {
        return new GetMyCardsQuery(view: $view, actorId: (string)$this->actor->id());
    }
}
