<?php

declare(strict_types=1);

namespace App\Daily\Application\Dto;

final readonly class DailyPage
{
    /**
     * @param list<array<string, mixed>> $events
     * @param list<DailyCardEntry> $tasks
     * @param list<DailyCardEntry> $recurrentTasks
     * @param list<DailyCardEntry> $stickers
     */
    public function __construct(
        public string $date,
        public array $events,
        public array $tasks,
        public array $recurrentTasks,
        public array $stickers,
    ) {
    }
}
