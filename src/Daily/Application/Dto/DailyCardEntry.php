<?php

declare(strict_types=1);

namespace App\Daily\Application\Dto;

final readonly class DailyCardEntry
{
    /**
     * @param list<string> $assigneeIds
     */
    public function __construct(
        public string $projectId,
        public string $projectName,
        public string $columnId,
        public string $columnName,
        public string $cardId,
        public string $cardTitle,
        public ?string $dueDate,
        public ?string $executorId,
        public array $assigneeIds,
        public ?string $occurrencePeriod,
        public ?string $occurrenceState,
        public ?string $occurrenceTime,
    ) {
    }
}
