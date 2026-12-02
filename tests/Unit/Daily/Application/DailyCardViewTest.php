<?php

declare(strict_types=1);

namespace App\Tests\Unit\Daily\Application;

use App\Board\Domain\Entity\Board;
use App\Board\Domain\Entity\Card;
use App\Board\Domain\Entity\Column;
use App\Daily\Application\Service\DailyCardView;
use App\Project\Domain\Entity\Project;
use App\User\Domain\Entity\User;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class DailyCardViewTest extends TestCase
{
    public function testEntryMapsCardFieldsWithoutOccurrence(): void
    {
        $project = Project::create(Uuid::uuid4(), 'Project');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'Project');
        $column = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);
        $card = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Task', '', 0);

        $entry = DailyCardView::entry($project, $column, $card);

        self::assertSame((string) $project->id(), $entry->projectId);
        self::assertSame('Project', $entry->projectName);
        self::assertSame((string) $column->id(), $entry->columnId);
        self::assertSame('To Do', $entry->columnName);
        self::assertSame((string) $card->id(), $entry->cardId);
        self::assertSame('Task', $entry->cardTitle);
        self::assertNull($entry->dueDate);
        self::assertNull($entry->executorId);
        self::assertSame([], $entry->assigneeIds);
        self::assertNull($entry->occurrencePeriod);
        self::assertNull($entry->occurrenceState);
    }

    public function testEntryMapsDueDateExecutorAssigneesAndOccurrence(): void
    {
        $project = Project::create(Uuid::uuid4(), 'Project');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'Project');
        $column = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);
        $card = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Task', '', 0);
        $executor = User::create(Uuid::uuid4(), 'executor@example.com', 'hash', 'Executor');
        $assignee = User::create(Uuid::uuid4(), 'assignee@example.com', 'hash', 'Assignee');
        $card->assignExecutor($executor);
        $card->assign($assignee);
        $card->changeDueDate(new \DateTimeImmutable('2026-12-05'));

        $entry = DailyCardView::entry($project, $column, $card, ['period' => '2026-12-01', 'state' => 'pending']);

        self::assertSame('2026-12-05', $entry->dueDate);
        self::assertSame((string) $executor->id(), $entry->executorId);
        self::assertSame([(string) $assignee->id()], $entry->assigneeIds);
        self::assertSame('2026-12-01', $entry->occurrencePeriod);
        self::assertSame('pending', $entry->occurrenceState);
    }
}
