<?php

declare(strict_types=1);

namespace App\Tests\Unit\Board\Domain\Entity;

use App\Board\Domain\Entity\Card;
use App\Board\Domain\Entity\Label;
use App\Board\Domain\Event\CardArchived;
use App\Board\Domain\Event\CardAssigned;
use App\Board\Domain\Event\CardChecklistChanged;
use App\Board\Domain\Event\CardCompleted;
use App\Board\Domain\Event\CardCreated;
use App\Board\Domain\Event\CardDeleted;
use App\Board\Domain\Event\CardExecutorAssigned;
use App\Board\Domain\Event\CardExecutorUnassigned;
use App\Board\Domain\Event\CardFieldChanged;
use App\Board\Domain\Event\CardLabelAdded;
use App\Board\Domain\Event\CardLabelRemoved;
use App\Board\Domain\Event\CardMoved;
use App\Board\Domain\Event\CardRecurrenceChanged;
use App\Board\Domain\Event\CardRestored;
use App\Board\Domain\Event\CardUnassigned;
use App\Board\Domain\Event\CardUncompleted;
use App\Board\Domain\Exception\CardAlreadyPublishedException;
use App\Board\Domain\Exception\CardLinkException;
use App\Board\Domain\Exception\ChecklistItemNotFoundException;
use App\Board\Domain\Exception\ChecklistLimitException;
use App\Board\Domain\ValueObject\RecurrenceRule;
use App\User\Domain\Entity\User;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class CardTest extends TestCase
{
    private function createCard(int $position = 0): Card
    {
        $card = Card::create(Uuid::uuid4(), Uuid::uuid4(), Uuid::uuid4(), '  Title  ', 'Description', $position);
        $card->releaseEvents();

        return $card;
    }

    public function testCreateTrimsTitleAndKeepsDescription(): void
    {
        $card = Card::create(Uuid::uuid4(), Uuid::uuid4(), Uuid::uuid4(), '  Title  ', 'Description', 0);

        self::assertSame('Title', $card->title());
        self::assertSame('Description', $card->description());
        self::assertFalse($card->isArchived());
        self::assertNull($card->dueDate());
    }

    public function testCreateRecordsCardCreatedEvent(): void
    {
        $cardId = Uuid::uuid4();
        $creatorId = Uuid::uuid4();

        $card = Card::create($cardId, Uuid::uuid4(), $creatorId, 'Title', '', 0);

        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardCreated::class, $events[0]);
        self::assertSame($cardId->toString(), $events[0]->cardId);
        self::assertSame($creatorId->toString(), $events[0]->actorId);
    }

    public function testDraftCreateRecordsNoEvents(): void
    {
        $card = Card::create(Uuid::uuid4(), Uuid::uuid4(), Uuid::uuid4(), 'Title', '', 0, null, true);

        self::assertTrue($card->isDraft());
        self::assertSame([], $card->releaseEvents());
    }

    public function testDraftMutationsRecordNoEvents(): void
    {
        $card = Card::create(Uuid::uuid4(), Uuid::uuid4(), Uuid::uuid4(), 'Title', '', 0, null, true);
        $actorId = Uuid::uuid4();

        $card->changeTitle('New Title', $actorId);
        $card->changeDescription('New description', $actorId);
        $card->changeDueDate(new \DateTimeImmutable('2026-12-01'), $actorId);
        $card->addChecklistItem(Uuid::uuid4(), 'Item', $actorId);
        $card->complete($actorId);
        $card->uncomplete($actorId);
        $card->archive();
        $card->restore();
        $card->changeRecurrence(RecurrenceRule::weekly([1]), $actorId);

        self::assertSame([], $card->releaseEvents());
        self::assertSame('New Title', $card->title());
    }

    public function testPublishResetsCreatedAtAndRecordsCardCreatedForCreator(): void
    {
        $creatorId = Uuid::uuid4();
        $card = Card::create(Uuid::uuid4(), Uuid::uuid4(), $creatorId, 'Title', '', 0, null, true);
        $originalCreatedAt = $card->createdAt();

        usleep(1000);
        $card->publish();

        self::assertFalse($card->isDraft());
        self::assertGreaterThan($originalCreatedAt, $card->createdAt());
        self::assertSame($card->createdAt(), $card->updatedAt());

        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardCreated::class, $events[0]);
        self::assertSame($card->id()->toString(), $events[0]->aggregateRootId);
        self::assertSame($creatorId->toString(), $events[0]->actorId);
    }

    public function testPublishUsesActorAsEventActor(): void
    {
        $card = Card::create(Uuid::uuid4(), Uuid::uuid4(), Uuid::uuid4(), 'Title', '', 0, null, true);
        $actorId = Uuid::uuid4();

        $card->publish($actorId);

        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertSame($actorId->toString(), $events[0]->actorId);
    }

    public function testEventsRecordAgainAfterPublish(): void
    {
        $card = Card::create(Uuid::uuid4(), Uuid::uuid4(), Uuid::uuid4(), 'Title', '', 0, null, true);
        $card->publish();
        $card->releaseEvents();

        $card->changeTitle('New Title');

        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardFieldChanged::class, $events[0]);
    }

    public function testPublishThrowsWhenCardIsAlreadyPublished(): void
    {
        $card = $this->createCard();

        $this->expectException(CardAlreadyPublishedException::class);

        $card->publish();
    }

    public function testCreateRejectsEmptyTitle(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Card::create(Uuid::uuid4(), Uuid::uuid4(), Uuid::uuid4(), '  ', '', 0);
    }

    public function testCreateRejectsNegativePosition(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Card::create(Uuid::uuid4(), Uuid::uuid4(), Uuid::uuid4(), 'Title', '', -1);
    }

    public function testChangeTitleRecordsEvent(): void
    {
        $card = $this->createCard();
        $actorId = Uuid::uuid4();

        $card->changeTitle('New Title', $actorId);

        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardFieldChanged::class, $events[0]);
        self::assertSame('title', $events[0]->field);
        self::assertSame('Title', $events[0]->oldValue);
        self::assertSame('New Title', $events[0]->newValue);
        self::assertSame($actorId->toString(), $events[0]->actorId);
        self::assertSame('New Title', $card->title());
    }

    public function testChangeTitleToSameRecordsNoEvent(): void
    {
        $card = $this->createCard();

        $card->changeTitle('Title');

        self::assertSame([], $card->releaseEvents());
    }

    public function testChangeDescriptionPreservesMarkdownTrailingSpaces(): void
    {
        $card = $this->createCard();

        $card->changeDescription("line  \nnext");

        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardFieldChanged::class, $events[0]);
        self::assertSame('description', $events[0]->field);
        self::assertSame("line  \nnext", $card->description());

        $card->changeDescription("line  \nnext");
        self::assertSame([], $card->releaseEvents());
    }

    public function testChangeDueDateSetClearAndNoop(): void
    {
        $card = $this->createCard();
        $due = new \DateTimeImmutable('2026-12-01');

        $card->changeDueDate($due);
        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertSame('2026-12-01', $events[0]->newValue);
        self::assertSame('2026-12-01', $card->dueDate()->format('Y-m-d'));

        $card->changeDueDate($due);
        self::assertSame([], $card->releaseEvents());

        $card->changeDueDate(null);
        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertNull($events[0]->newValue);
        self::assertNull($card->dueDate());
    }

    public function testMoveToRecordsEventWithOldAndNewPositions(): void
    {
        $card = $this->createCard();
        $newColumnId = Uuid::uuid4();

        $card->moveTo($newColumnId, 2);

        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardMoved::class, $events[0]);
        self::assertSame(0, $events[0]->oldPosition);
        self::assertSame(2, $events[0]->newPosition);
        self::assertSame($newColumnId->toString(), $events[0]->newColumnId);
        self::assertSame(2, $card->position());
    }

    public function testMoveToSameColumnAndPositionRecordsNoEvent(): void
    {
        $card = $this->createCard();

        $card->moveTo($card->columnId(), 0);

        self::assertSame([], $card->releaseEvents());
    }

    public function testArchiveAndRestoreAreIdempotent(): void
    {
        $card = $this->createCard();

        $card->archive();
        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardArchived::class, $events[0]);
        self::assertTrue($card->isArchived());

        $card->archive();
        self::assertSame([], $card->releaseEvents());

        $card->restore();
        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardRestored::class, $events[0]);
        self::assertFalse($card->isArchived());

        $card->restore();
        self::assertSame([], $card->releaseEvents());
    }

    public function testDeleteRecordsEventWithColumnAndActor(): void
    {
        $card = Card::create(Uuid::uuid4(), Uuid::uuid4(), Uuid::uuid4(), 'Title', 'Description', 0);
        $card->releaseEvents();
        $actorId = Uuid::uuid4();

        $card->delete($actorId);

        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardDeleted::class, $events[0]);
        self::assertSame($card->id()->toString(), $events[0]->aggregateRootId);
        self::assertSame($card->columnId()->toString(), $events[0]->columnId);
        self::assertSame($actorId->toString(), $events[0]->getActorId());
    }

    public function testDeleteWithoutActorRecordsNullActor(): void
    {
        $card = $this->createCard();

        $card->delete();

        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardDeleted::class, $events[0]);
        self::assertNull($events[0]->getActorId());
    }

    public function testCompleteIsIdempotentAndRecordsEvent(): void
    {
        $card = $this->createCard();
        $actorId = Uuid::uuid4();

        $card->complete($actorId);

        self::assertNotNull($card->completedAt());
        self::assertTrue($card->completedBy()?->equals($actorId) ?? false);

        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardCompleted::class, $events[0]);
        self::assertSame($card->id()->toString(), $events[0]->cardId);
        self::assertSame($actorId->toString(), $events[0]->actorId);

        $card->complete($actorId);
        self::assertSame([], $card->releaseEvents());
    }

    public function testUncompleteIsIdempotentAndRecordsEvent(): void
    {
        $card = $this->createCard();
        $card->complete(Uuid::uuid4());
        $card->releaseEvents();
        $actorId = Uuid::uuid4();

        $card->uncomplete($actorId);

        self::assertNull($card->completedAt());
        self::assertNull($card->completedBy());

        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardUncompleted::class, $events[0]);
        self::assertSame($card->id()->toString(), $events[0]->cardId);
        self::assertSame($actorId->toString(), $events[0]->actorId);

        $card->uncomplete($actorId);
        self::assertSame([], $card->releaseEvents());
    }

    public function testAddAndRemoveLabel(): void
    {
        $card = $this->createCard();
        $label = Label::create(Uuid::uuid4(), Uuid::uuid4(), 'Bug', '#ff0000');

        $card->addLabel($label);
        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardLabelAdded::class, $events[0]);
        self::assertSame('Bug', $events[0]->labelName);
        self::assertCount(1, $card->labels());

        $card->addLabel($label);
        self::assertSame([], $card->releaseEvents());

        $card->removeLabel($label);
        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardLabelRemoved::class, $events[0]);
        self::assertCount(0, $card->labels());

        $card->removeLabel($label);
        self::assertSame([], $card->releaseEvents());
    }

    public function testAssignAndUnassign(): void
    {
        $card = $this->createCard();
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $card->assign($user);
        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardAssigned::class, $events[0]);
        self::assertSame('Alice', $events[0]->userName);
        self::assertCount(1, $card->assignees());

        $card->assign($user);
        self::assertSame([], $card->releaseEvents());

        $card->unassign($user);
        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardUnassigned::class, $events[0]);
        self::assertCount(0, $card->assignees());

        $card->unassign($user);
        self::assertSame([], $card->releaseEvents());
    }

    public function testExecutorAssignAndUnassign(): void
    {
        $card = $this->createCard();
        $alice = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $bob = User::create(Uuid::uuid4(), 'bob@example.com', 'hash', 'Bob');

        self::assertNull($card->executorId());

        $card->assignExecutor($alice);
        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardExecutorAssigned::class, $events[0]);
        self::assertSame('Alice', $events[0]->userName);
        self::assertTrue($card->executorId()?->equals($alice->id()));

        $card->assignExecutor($alice);
        self::assertSame([], $card->releaseEvents());

        $card->assignExecutor($bob);
        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardExecutorAssigned::class, $events[0]);
        self::assertTrue($card->executorId()?->equals($bob->id()));

        $card->unassignExecutor($alice);
        self::assertSame([], $card->releaseEvents());

        $card->unassignExecutor($bob);
        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardExecutorUnassigned::class, $events[0]);
        self::assertSame('Bob', $events[0]->userName);
        self::assertNull($card->executorId());

        $card->unassignExecutor($bob);
        self::assertSame([], $card->releaseEvents());
    }

    public function testExecutorIsIndependentFromAssignees(): void
    {
        $card = $this->createCard();
        $alice = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $card->assignExecutor($alice);
        $card->assign($alice);
        $events = $card->releaseEvents();
        self::assertCount(2, $events);
        self::assertInstanceOf(CardExecutorAssigned::class, $events[0]);
        self::assertInstanceOf(CardAssigned::class, $events[1]);
        self::assertCount(1, $card->assignees());
        self::assertTrue($card->executorId()?->equals($alice->id()));

        $card->unassign($alice);
        self::assertCount(0, $card->assignees());
        self::assertTrue($card->executorId()?->equals($alice->id()));
    }

    public function testLinksAndUnlinksAnotherCard(): void
    {
        $card = $this->createCard();
        $other = Card::create(Uuid::uuid4(), $card->columnId(), Uuid::uuid4(), 'Other', '', 1);

        self::assertNull($card->linkedCardId());

        $card->changeLinkedCard($other->id());
        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardFieldChanged::class, $events[0]);
        self::assertSame('linked_card', $events[0]->field);
        self::assertNull($events[0]->oldValue);
        self::assertSame((string) $other->id(), $events[0]->newValue);
        self::assertTrue($card->linkedCardId()?->equals($other->id()));

        $card->changeLinkedCard($other->id());
        self::assertSame([], $card->releaseEvents());

        $card->changeLinkedCard(null);
        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertSame('linked_card', $events[0]->field);
        self::assertSame((string) $other->id(), $events[0]->oldValue);
        self::assertNull($events[0]->newValue);
        self::assertNull($card->linkedCardId());

        $card->changeLinkedCard(null);
        self::assertSame([], $card->releaseEvents());
    }

    public function testRejectsLinkingCardToItself(): void
    {
        $card = $this->createCard();

        $this->expectException(CardLinkException::class);

        $card->changeLinkedCard($card->id());
    }

    public function testNewCardHasNoRecurrence(): void
    {
        self::assertNull($this->createCard()->recurrence());
    }

    public function testChangeRecurrenceSetsRuleAndRecordsEvent(): void
    {
        $card = $this->createCard();
        $actorId = Uuid::uuid4();

        $card->changeRecurrence(RecurrenceRule::weekly([1, 3]), $actorId);

        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardRecurrenceChanged::class, $events[0]);
        self::assertNull($events[0]->oldKind);
        self::assertSame('weekly', $events[0]->newKind);
        self::assertSame($actorId->toString(), $events[0]->actorId);
        self::assertTrue(RecurrenceRule::weekly([1, 3])->equals($card->recurrence()));
    }

    public function testChangeRecurrenceToEqualRuleRecordsNoEvent(): void
    {
        $card = $this->createCard();
        $card->changeRecurrence(RecurrenceRule::weekly([3, 1]));
        $card->releaseEvents();

        $card->changeRecurrence(RecurrenceRule::weekly([1, 3, 3]));

        self::assertSame([], $card->releaseEvents());
    }

    public function testChangeRecurrenceCanRemoveTheRule(): void
    {
        $card = $this->createCard();
        $card->changeRecurrence(RecurrenceRule::weekly([5]));
        $card->changeRecurrence(RecurrenceRule::weekly([1, 2, 3, 4, 5, 6, 7]));
        $card->releaseEvents();

        $card->changeRecurrence(null);

        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertSame('weekly', $events[0]->oldKind);
        self::assertNull($events[0]->newKind);
        self::assertNull($card->recurrence());

        $card->changeRecurrence(null);
        self::assertSame([], $card->releaseEvents());
    }

    public function testChangingRecurrenceClearsTheDueDate(): void
    {
        $card = $this->createCard();
        $actorId = Uuid::uuid4();
        $card->changeDueDate(new \DateTimeImmutable('2026-12-01'), $actorId);
        $card->releaseEvents();

        $card->changeRecurrence(RecurrenceRule::weekly([1, 3]), $actorId);

        $events = $card->releaseEvents();
        self::assertCount(2, $events);
        self::assertInstanceOf(CardFieldChanged::class, $events[0]);
        self::assertSame('due_date', $events[0]->field);
        self::assertSame('2026-12-01', $events[0]->oldValue);
        self::assertNull($events[0]->newValue);
        self::assertInstanceOf(CardRecurrenceChanged::class, $events[1]);
        self::assertNull($events[1]->oldKind);
        self::assertSame('weekly', $events[1]->newKind);
        self::assertNull($card->dueDate());
    }

    public function testChangingDueDateClearsTheRecurrence(): void
    {
        $card = $this->createCard();
        $actorId = Uuid::uuid4();
        $card->changeRecurrence(RecurrenceRule::weekly([6, 7]), $actorId);
        $card->releaseEvents();

        $card->changeDueDate(new \DateTimeImmutable('2026-12-01'), $actorId);

        $events = $card->releaseEvents();
        self::assertCount(2, $events);
        self::assertInstanceOf(CardRecurrenceChanged::class, $events[0]);
        self::assertSame('weekly', $events[0]->oldKind);
        self::assertNull($events[0]->newKind);
        self::assertInstanceOf(CardFieldChanged::class, $events[1]);
        self::assertSame('due_date', $events[1]->field);
        self::assertNull($events[1]->oldValue);
        self::assertSame('2026-12-01', $events[1]->newValue);
        self::assertNull($card->recurrence());
        self::assertSame('2026-12-01', $card->dueDate()?->format('Y-m-d'));
    }

    public function testClearingOneScheduleDoesNotClearTheOther(): void
    {
        $card = $this->createCard();
        $card->changeDueDate(new \DateTimeImmutable('2026-12-01'));
        $card->releaseEvents();

        $card->changeRecurrence(null);
        self::assertSame([], $card->releaseEvents());
        self::assertSame('2026-12-01', $card->dueDate()?->format('Y-m-d'));

        $card->changeRecurrence(RecurrenceRule::weekly([1, 2, 3, 4, 5, 6, 7]));
        $card->releaseEvents();

        $card->changeDueDate(null);
        self::assertSame([], $card->releaseEvents());
        $rule = $card->recurrence();
        self::assertNotNull($rule);
        self::assertSame('weekly', $rule->kind()->value);
    }

    public function testNewCardHasEmptyChecklist(): void
    {
        self::assertSame([], $this->createCard()->checklist());
    }

    public function testAddChecklistItemAppendsInOrderAndRecordsEvent(): void
    {
        $card = $this->createCard();
        $actorId = Uuid::uuid4();
        $first = Uuid::uuid4();
        $second = Uuid::uuid4();

        $card->addChecklistItem($first, '  First  ', $actorId);
        $card->addChecklistItem($second, 'Second', $actorId);

        self::assertSame(
            [
                ['id' => $first->toString(), 'text' => 'First', 'done' => false],
                ['id' => $second->toString(), 'text' => 'Second', 'done' => false],
            ],
            $card->checklist(),
        );

        $events = $card->releaseEvents();
        self::assertCount(2, $events);
        self::assertInstanceOf(CardChecklistChanged::class, $events[0]);
        self::assertSame('added', $events[0]->action);
        self::assertSame($first->toString(), $events[0]->itemId);
        self::assertSame('First', $events[0]->itemText);
        self::assertFalse($events[0]->done);
        self::assertSame($actorId->toString(), $events[0]->actorId);
    }

    public function testAddChecklistItemRejectsEmptyText(): void
    {
        $card = $this->createCard();

        $this->expectException(\InvalidArgumentException::class);

        $card->addChecklistItem(Uuid::uuid4(), '   ');
    }

    public function testAddChecklistItemRejectsTextOverTheLimit(): void
    {
        $card = $this->createCard();

        $this->expectException(\InvalidArgumentException::class);

        $card->addChecklistItem(Uuid::uuid4(), str_repeat('a', Card::CHECKLIST_TEXT_MAX_LENGTH + 1));
    }

    public function testAddChecklistItemEnforcesTheItemLimit(): void
    {
        $card = $this->createCard();
        for ($i = 0; $i < Card::CHECKLIST_MAX_ITEMS; $i++) {
            $card->addChecklistItem(Uuid::uuid4(), 'Item ' . $i);
        }
        $card->releaseEvents();

        $this->expectException(ChecklistLimitException::class);

        $card->addChecklistItem(Uuid::uuid4(), 'One too many');
    }

    public function testSetChecklistItemDoneTogglesAndRecordsEvent(): void
    {
        $card = $this->createCard();
        $itemId = Uuid::uuid4();
        $card->addChecklistItem($itemId, 'Task');
        $card->releaseEvents();
        $actorId = Uuid::uuid4();

        $card->setChecklistItemDone($itemId, true, $actorId);

        self::assertTrue($card->checklist()[0]['done']);
        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardChecklistChanged::class, $events[0]);
        self::assertSame('toggled', $events[0]->action);
        self::assertSame($itemId->toString(), $events[0]->itemId);
        self::assertSame('Task', $events[0]->itemText);
        self::assertTrue($events[0]->done);
        self::assertSame($actorId->toString(), $events[0]->actorId);

        $card->setChecklistItemDone($itemId, true, $actorId);
        self::assertSame([], $card->releaseEvents());
    }

    public function testSetChecklistItemDoneUnknownItemThrows(): void
    {
        $card = $this->createCard();

        $this->expectException(ChecklistItemNotFoundException::class);

        $card->setChecklistItemDone(Uuid::uuid4(), true);
    }

    public function testRemoveChecklistItemRemovesItAndRecordsEvent(): void
    {
        $card = $this->createCard();
        $kept = Uuid::uuid4();
        $removed = Uuid::uuid4();
        $card->addChecklistItem($kept, 'Keep');
        $card->addChecklistItem($removed, 'Remove');
        $card->releaseEvents();
        $actorId = Uuid::uuid4();

        $card->removeChecklistItem($removed, $actorId);

        self::assertSame(
            [['id' => $kept->toString(), 'text' => 'Keep', 'done' => false]],
            $card->checklist(),
        );
        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardChecklistChanged::class, $events[0]);
        self::assertSame('removed', $events[0]->action);
        self::assertSame($removed->toString(), $events[0]->itemId);
        self::assertSame('Remove', $events[0]->itemText);
        self::assertFalse($events[0]->done);
        self::assertSame($actorId->toString(), $events[0]->actorId);
    }

    public function testRemoveChecklistItemUnknownItemThrows(): void
    {
        $card = $this->createCard();

        $this->expectException(ChecklistItemNotFoundException::class);

        $card->removeChecklistItem(Uuid::uuid4());
    }

    public function testReorderChecklistItemMovesItAndRecordsEvent(): void
    {
        $card = $this->createCard();
        $first = Uuid::uuid4();
        $second = Uuid::uuid4();
        $third = Uuid::uuid4();
        $card->addChecklistItem($first, 'First');
        $card->addChecklistItem($second, 'Second');
        $card->addChecklistItem($third, 'Third');
        $card->setChecklistItemDone($second, true);
        $card->releaseEvents();
        $actorId = Uuid::uuid4();

        $card->reorderChecklistItem($second, 0, $actorId);

        self::assertSame(
            [
                ['id' => $second->toString(), 'text' => 'Second', 'done' => true],
                ['id' => $first->toString(), 'text' => 'First', 'done' => false],
                ['id' => $third->toString(), 'text' => 'Third', 'done' => false],
            ],
            $card->checklist(),
        );
        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardChecklistChanged::class, $events[0]);
        self::assertSame('reordered', $events[0]->action);
        self::assertSame($second->toString(), $events[0]->itemId);
        self::assertSame('Second', $events[0]->itemText);
        self::assertTrue($events[0]->done);
        self::assertSame($actorId->toString(), $events[0]->actorId);
    }

    public function testReorderChecklistItemToSamePositionRecordsNothing(): void
    {
        $card = $this->createCard();
        $itemId = Uuid::uuid4();
        $card->addChecklistItem($itemId, 'Task');
        $card->releaseEvents();

        $card->reorderChecklistItem($itemId, 0);

        self::assertSame(
            [['id' => $itemId->toString(), 'text' => 'Task', 'done' => false]],
            $card->checklist(),
        );
        self::assertSame([], $card->releaseEvents());
    }

    public function testReorderChecklistItemClampsOutOfRangePosition(): void
    {
        $card = $this->createCard();
        $first = Uuid::uuid4();
        $second = Uuid::uuid4();
        $card->addChecklistItem($first, 'First');
        $card->addChecklistItem($second, 'Second');
        $card->releaseEvents();

        $card->reorderChecklistItem($first, 99);

        self::assertSame(
            [
                ['id' => $second->toString(), 'text' => 'Second', 'done' => false],
                ['id' => $first->toString(), 'text' => 'First', 'done' => false],
            ],
            $card->checklist(),
        );
    }

    public function testReorderChecklistItemUnknownItemThrows(): void
    {
        $card = $this->createCard();

        $this->expectException(ChecklistItemNotFoundException::class);

        $card->reorderChecklistItem(Uuid::uuid4(), 0);
    }
}
