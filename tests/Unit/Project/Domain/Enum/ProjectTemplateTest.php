<?php

declare(strict_types=1);

namespace App\Tests\Unit\Project\Domain\Enum;

use App\Board\Domain\Enum\ColumnKind;
use App\Project\Domain\Enum\ProjectTemplate;
use PHPUnit\Framework\TestCase;

final class ProjectTemplateTest extends TestCase
{
    public function testSlugsRoundTrip(): void
    {
        self::assertSame(ProjectTemplate::Kanban, ProjectTemplate::from('kanban'));
        self::assertSame(ProjectTemplate::TodoStickers, ProjectTemplate::from('todo-stickers'));
        self::assertSame(ProjectTemplate::Recurrent, ProjectTemplate::from('recurrent'));
        self::assertNull(ProjectTemplate::tryFrom('bogus'));
    }

    public function testKanbanColumns(): void
    {
        $this->assertThreeTaskColumns(ProjectTemplate::Kanban);
    }

    public function testTodoStickersColumns(): void
    {
        $columns = ProjectTemplate::TodoStickers->columns();

        self::assertCount(1, $columns);
        self::assertSame('To-do', $columns[0]->name);
        self::assertSame(ColumnKind::Sticker, $columns[0]->kind);
    }

    public function testRecurrentColumns(): void
    {
        $this->assertThreeTaskColumns(ProjectTemplate::Recurrent);
    }

    private function assertThreeTaskColumns(ProjectTemplate $template): void
    {
        $columns = $template->columns();

        self::assertSame(
            ['To Do', 'In Progress', 'Done'],
            array_map(static fn($column): string => $column->name, $columns),
        );
        self::assertSame(
            [ColumnKind::Task, ColumnKind::Task, ColumnKind::Task],
            array_map(static fn($column): ColumnKind => $column->kind, $columns),
        );
    }
}
