<?php

declare(strict_types=1);

namespace App\Board\Domain\Enum;

enum DailyTasksMode: string
{
    case All = 'all';
    case Assigned = 'assigned';
}
