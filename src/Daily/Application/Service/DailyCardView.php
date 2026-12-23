<?php

declare(strict_types=1);

namespace App\Daily\Application\Service;

use App\Board\Domain\Entity\Card;
use App\Board\Domain\Entity\Column;
use App\Daily\Application\Dto\DailyCardEntry;
use App\Project\Domain\Entity\Project;
use App\User\Domain\Entity\User;

/**
 * API representation of a card inside a daily group.
 */
final class DailyCardView
{
    /**
     * @param array{period: string, state: string, time: string, timezone: string}|null $occurrence
     */
    public static function entry(Project $project, Column $column, Card $card, ?array $occurrence = null): DailyCardEntry
    {
        return new DailyCardEntry(
            projectId: (string)$project->id(),
            projectName: $project->name(),
            columnId: (string)$column->id(),
            columnName: $column->name(),
            cardId: (string)$card->id(),
            cardTitle: $card->title(),
            dueDate: $card->dueDate()?->format('Y-m-d'),
            executorId: $card->executorId()?->toString(),
            assigneeIds: array_values(array_map(
                static fn(User $user): string => (string)$user->id(),
                $card->assignees()->toArray(),
            )),
            occurrencePeriod: $occurrence['period'] ?? null,
            occurrenceState: $occurrence['state'] ?? null,
            occurrenceTime: $occurrence['time'] ?? null,
        );
    }
}
