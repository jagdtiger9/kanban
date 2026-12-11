<?php

declare(strict_types=1);

namespace App\Board\Domain\Enum;

enum RecurrenceTimeMode: string
{
    case Project = 'project';
    case User = 'user';
}
