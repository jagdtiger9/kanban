<?php

declare(strict_types=1);

namespace App\Tests\Integration\Board\Infrastructure;

use App\Board\Domain\Entity\Board;
use App\Board\Domain\Entity\Card;
use App\Board\Domain\Entity\Column;
use App\Board\Domain\Entity\Label;
use App\Board\Domain\Repository\BoardRepository;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\ColumnRepository;
use App\Board\Domain\Repository\LabelRepository;
use App\Board\Domain\ValueObject\RecurrenceRule;
use App\Tests\Integration\DatabaseTestCase;
use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;
use Doctrine\ORM\PersistentCollection;
use Ramsey\Uuid\Uuid;

final class DoctrineCardRepositoryTest extends DatabaseTestCase
{
    private BoardRepository $boards;
    private ColumnRepository $columns;
    private CardRepository $cards;
    private LabelRepository $labels;
    private UserRepository $users;

    protected function setUp(): void
    {
        parent::setUp();
        $this->boards = $this->repo(BoardRepository::class);
        $this->columns = $this->repo(ColumnRepository::class);
        $this->cards = $this->repo(CardRepository::class);
        $this->labels = $this->repo(LabelRepository::class);
        $this->users = $this->repo(UserRepository::class);
    }

    public function testFindByColumnOrdersByPosition(): void
    {
        $column = $this->column();

        $c2 = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Third', '', 2);
        $c0 = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'First', '', 0);
        $c1 = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Second', '', 1);
        foreach ([$c2, $c0, $c1] as $card) {
            $this->cards->save($card);
        }
        $this->em()->flush();
        $this->em()->clear();

        $cards = $this->cards->findByColumn($column->id());

        self::assertSame(
            ['First', 'Second', 'Third'],
            array_map(
                static fn(Card $c): string => $c->title(),
                $cards,
            )
        );
    }

    public function testCardRelationsPersistThroughJoinTables(): void
    {
        $column = $this->column();
        $board = $this->boards->findById($column->boardId());
        $label = Label::create(Uuid::uuid4(), $board->id(), 'Bug', '#ff0000');
        $this->labels->save($label);
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $this->users->save($user);

        $card = Card::create(Uuid::uuid4(), $column->id(), $user->id(), 'Card', '', 0, new \DateTimeImmutable('2026-12-01'));
        $card->addLabel($label);
        $card->assign($user);
        $this->cards->save($card);
        $this->em()->flush();
        $this->em()->clear();

        $reloaded = $this->cards->findById($card->id());

        self::assertNotNull($reloaded);
        self::assertCount(1, $reloaded->labels());
        self::assertTrue($reloaded->labels()->first()->id()->equals($label->id()));
        self::assertCount(1, $reloaded->assignees());
        self::assertTrue($reloaded->assignees()->first()->id()->equals($user->id()));
        self::assertSame('2026-12-01', $reloaded->dueDate()->format('Y-m-d'));
    }

    public function testExecutorRoundTrip(): void
    {
        $column = $this->column();
        $user = User::create(Uuid::uuid4(), 'bob@example.com', 'hash', 'Bob');
        $this->users->save($user);

        $card = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Card', '', 0);
        $card->assignExecutor($user);
        $this->cards->save($card);
        $this->em()->flush();
        $this->em()->clear();

        $reloaded = $this->cards->findById($card->id());
        self::assertNotNull($reloaded);
        self::assertNotNull($reloaded->executorId());
        self::assertTrue($reloaded->executorId()->equals($user->id()));

        $reloaded->unassignExecutor($user);
        $this->cards->save($reloaded);
        $this->em()->flush();
        $this->em()->clear();

        $cleared = $this->cards->findById($card->id());
        self::assertNotNull($cleared);
        self::assertNull($cleared->executorId());
    }

    public function testCountByColumnCountsOnlyThatColumnsCards(): void
    {
        $column = $this->column();
        $otherColumn = Column::create(Uuid::uuid4(), $column->boardId(), 'Done', 1);
        $this->columns->save($otherColumn);

        $this->cards->save(Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'A', '', 0));
        $this->cards->save(Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'B', '', 1));
        $this->cards->save(Card::create(Uuid::uuid4(), $otherColumn->id(), Uuid::uuid4(), 'C', '', 0));
        $this->em()->flush();
        $this->em()->clear();

        self::assertSame(2, $this->cards->countByColumn($column->id()));
        self::assertSame(1, $this->cards->countByColumn($otherColumn->id()));
        self::assertSame(0, $this->cards->countByColumn(Uuid::uuid4()));
    }

    public function testRecurrenceRuleRoundTrip(): void
    {
        $column = $this->column();
        $card = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Recurring', '', 0);
        $card->changeRecurrence(RecurrenceRule::weekly([1, 3, 5]));
        $this->cards->save($card);
        $this->em()->flush();
        $this->em()->clear();

        $reloaded = $this->cards->findById($card->id());
        self::assertNotNull($reloaded);
        self::assertNotNull($reloaded->recurrence());
        self::assertTrue(RecurrenceRule::weekly([1, 3, 5])->equals($reloaded->recurrence()));

        $reloaded->changeRecurrence(null);
        $this->cards->save($reloaded);
        $this->em()->flush();
        $this->em()->clear();

        $cleared = $this->cards->findById($card->id());
        self::assertNotNull($cleared);
        self::assertNull($cleared->recurrence());
    }

    public function testCompletionRoundTrip(): void
    {
        $column = $this->column();
        $user = User::create(Uuid::uuid4(), 'carol@example.com', 'hash', 'Carol');
        $this->users->save($user);

        $card = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Sticker', '', 0);
        $card->complete($user->id());
        $this->cards->save($card);
        $this->em()->flush();
        $this->em()->clear();

        $reloaded = $this->cards->findById($card->id());
        self::assertNotNull($reloaded);
        self::assertNotNull($reloaded->completedAt());
        self::assertTrue($reloaded->completedBy()?->equals($user->id()) ?? false);

        $reloaded->uncomplete($user->id());
        $this->cards->save($reloaded);
        $this->em()->flush();
        $this->em()->clear();

        $cleared = $this->cards->findById($card->id());
        self::assertNotNull($cleared);
        self::assertNull($cleared->completedAt());
        self::assertNull($cleared->completedBy());
    }

    // Child-row cascades are enforced by migration FKs; this schema is built from
    // entity metadata by SchemaTool and has only the ORM-declared join-table FKs.
    public function testRemoveDeletesOnlyTheCardRow(): void
    {
        $column = $this->column();
        $user = User::create(Uuid::uuid4(), 'dave@example.com', 'hash', 'Dave');
        $this->users->save($user);
        $board = $this->boards->findById($column->boardId());
        $label = Label::create(Uuid::uuid4(), $board->id(), 'Bug', '#ff0000');
        $this->labels->save($label);

        $card = Card::create(Uuid::uuid4(), $column->id(), $user->id(), 'Card', '', 0);
        $card->addLabel($label);
        $card->assign($user);
        $this->cards->save($card);
        $cardId = $card->id();
        $this->em()->flush();
        $this->em()->clear();

        $reloaded = $this->cards->findById($cardId);
        self::assertNotNull($reloaded);
        $this->cards->remove($reloaded);
        $this->em()->flush();
        $this->em()->clear();

        self::assertNull($this->cards->findById($cardId));
        self::assertNotNull($this->labels->findById($label->id()));
        self::assertNotNull($this->users->findById($user->id()));
    }

    public function testFindActiveByColumnsFiltersAndFetchesAssignees(): void
    {
        $column = $this->column();
        $otherColumn = Column::create(Uuid::uuid4(), $column->boardId(), 'Done', 1);
        $this->columns->save($otherColumn);
        $user = User::create(Uuid::uuid4(), 'eve@example.com', 'hash', 'Eve');
        $this->users->save($user);

        $active = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Active', '', 0);
        $active->assign($user);
        $completed = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Completed', '', 1);
        $completed->complete($user->id());
        $archived = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Archived', '', 2);
        $archived->archive();
        $elsewhere = Card::create(Uuid::uuid4(), $otherColumn->id(), Uuid::uuid4(), 'Elsewhere', '', 0);
        foreach ([$active, $completed, $archived, $elsewhere] as $card) {
            $this->cards->save($card);
        }
        $this->em()->flush();
        $this->em()->clear();

        $cards = $this->cards->findActiveByColumns([$column->id()]);

        self::assertSame(['Active'], array_map(
            static fn(Card $c): string => $c->title(),
            $cards,
        ));
        $assignees = $cards[0]->assignees();
        self::assertInstanceOf(PersistentCollection::class, $assignees);
        self::assertTrue($assignees->isInitialized());
        self::assertCount(1, $assignees);
        self::assertSame([], $this->cards->findActiveByColumns([]));
    }

    public function testFindActiveByColumnsExcludesDrafts(): void
    {
        $column = $this->column();

        $active = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Active', '', 0);
        $draft = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Draft', '', 1, null, true);
        $this->cards->save($active);
        $this->cards->save($draft);
        $this->em()->flush();
        $this->em()->clear();

        $cards = $this->cards->findActiveByColumns([$column->id()]);

        self::assertSame(['Active'], array_map(
            static fn(Card $c): string => $c->title(),
            $cards,
        ));
        self::assertCount(2, $this->cards->findByColumn($column->id()));
    }

    public function testFindActiveByColumnsCanLimitToRecurringCards(): void
    {
        $column = $this->column();
        $plain = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Plain', '', 0);
        $recurring = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Recurring', '', 1);
        $recurring->changeRecurrence(RecurrenceRule::weekly([1]));
        $this->cards->save($plain);
        $this->cards->save($recurring);
        $this->em()->flush();
        $this->em()->clear();

        $cards = $this->cards->findActiveByColumns([$column->id()], true);

        self::assertSame(['Recurring'], array_map(
            static fn(Card $c): string => $c->title(),
            $cards,
        ));
    }

    public function testFindByAssigneeReturnsOnlyAssignedCardsAcrossColumns(): void
    {
        $column = $this->column();
        $otherColumn = Column::create(Uuid::uuid4(), $column->boardId(), 'Done', 1);
        $this->columns->save($otherColumn);
        $user = User::create(Uuid::uuid4(), 'frank@example.com', 'hash', 'Frank');
        $otherUser = User::create(Uuid::uuid4(), 'grace@example.com', 'hash', 'Grace');
        $this->users->save($user);
        $this->users->save($otherUser);

        $assignedA = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'A', '', 0);
        $assignedA->assign($user);
        $assignedB = Card::create(Uuid::uuid4(), $otherColumn->id(), Uuid::uuid4(), 'B', '', 0);
        $assignedB->assign($user);
        $unrelated = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'C', '', 1);
        $unrelated->assign($otherUser);
        foreach ([$assignedA, $assignedB, $unrelated] as $card) {
            $this->cards->save($card);
        }
        $this->em()->flush();
        $this->em()->clear();

        $cards = $this->cards->findByAssignee($user->id());

        $titles = array_map(static fn(Card $c): string => $c->title(), $cards);
        sort($titles);
        self::assertSame(['A', 'B'], $titles);
        self::assertSame([], $this->cards->findByAssignee(Uuid::uuid4()));
    }

    public function testNullifyCreatorClearsOnlyThatUsersCards(): void
    {
        $column = $this->column();
        $userId = Uuid::uuid4();
        $otherUserId = Uuid::uuid4();
        $mine = Card::create(Uuid::uuid4(), $column->id(), $userId, 'Mine', '', 0);
        $other = Card::create(Uuid::uuid4(), $column->id(), $otherUserId, 'Other', '', 1);
        $this->cards->save($mine);
        $this->cards->save($other);
        $this->em()->flush();
        $this->em()->clear();

        $this->cards->nullifyCreator($userId);

        self::assertNull($this->cards->findById($mine->id())?->creatorId());
        self::assertTrue($this->cards->findById($other->id())?->creatorId()?->equals($otherUserId));
    }

    public function testFindDraftsByCreatorReturnsOnlyThatUsersDrafts(): void
    {
        $column = $this->column();
        $userId = Uuid::uuid4();
        $otherUserId = Uuid::uuid4();
        $draft = Card::create(Uuid::uuid4(), $column->id(), $userId, 'Draft', '', 0, null, true);
        $active = Card::create(Uuid::uuid4(), $column->id(), $userId, 'Active', '', 1);
        $otherDraft = Card::create(Uuid::uuid4(), $column->id(), $otherUserId, 'Other draft', '', 2, null, true);
        foreach ([$draft, $active, $otherDraft] as $card) {
            $this->cards->save($card);
        }
        $this->em()->flush();
        $this->em()->clear();

        $drafts = $this->cards->findDraftsByCreator($userId);

        self::assertCount(1, $drafts);
        self::assertTrue($drafts[0]->id()->equals($draft->id()));
        self::assertSame([], $this->cards->findDraftsByCreator(Uuid::uuid4()));
    }

    public function testFindArchivedInvolvingMatchesEveryRoleAndLimits(): void
    {
        $column = $this->column();
        $user = User::create(Uuid::uuid4(), 'henry@example.com', 'hash', 'Henry');
        $this->users->save($user);

        $created = Card::create(Uuid::uuid4(), $column->id(), $user->id(), 'Created', '', 0);
        $executor = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Executor', '', 1);
        $executor->assignExecutor($user);
        $assignee = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Assignee', '', 2);
        $assignee->assign($user);
        $foreign = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Foreign', '', 3);
        $active = Card::create(Uuid::uuid4(), $column->id(), $user->id(), 'Active', '', 4);
        foreach ([$created, $executor, $assignee, $foreign] as $card) {
            $card->archive();
            $this->cards->save($card);
        }
        $this->cards->save($active);
        $this->em()->flush();
        $this->em()->clear();

        $titles = array_map(
            static fn(Card $c): string => $c->title(),
            $this->cards->findArchivedInvolving($user->id(), [$column->id()], 10),
        );

        sort($titles);
        self::assertSame(['Assignee', 'Created', 'Executor'], $titles);
        self::assertCount(2, $this->cards->findArchivedInvolving($user->id(), [$column->id()], 2));
        self::assertSame([], $this->cards->findArchivedInvolving($user->id(), [], 10));
    }

    private function column(): Column
    {
        $board = Board::create(Uuid::uuid4(), Uuid::uuid4(), 'Board');
        $this->boards->save($board);
        $column = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);
        $this->columns->save($column);
        $this->em()->flush();

        return $column;
    }
}
