<?php

declare(strict_types=1);

namespace App\Project\Domain\Enum;

use App\Board\Domain\Enum\ColumnKind;
use App\Project\Domain\ValueObject\ProjectTemplateColumn;

enum ProjectTemplate: string
{
    case Kanban = 'kanban';
    case TodoStickers = 'todo-stickers';
    case Recurrent = 'recurrent';

    /** @return list<ProjectTemplateColumn> */
    public function columns(): array
    {
        return match ($this) {
            self::TodoStickers => [
                new ProjectTemplateColumn('To-do', ColumnKind::Sticker),
            ],
            self::Kanban, self::Recurrent => [
                new ProjectTemplateColumn('To Do', ColumnKind::Task),
                new ProjectTemplateColumn('In Progress', ColumnKind::Task),
                new ProjectTemplateColumn('Done', ColumnKind::Task),
            ],
        };
    }
}
