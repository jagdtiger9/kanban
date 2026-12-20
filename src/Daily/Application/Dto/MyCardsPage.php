<?php

declare(strict_types=1);

namespace App\Daily\Application\Dto;

/**
 * One slice of the actor's cards. Active slices fill the due-date groups (relative to today
 * in the actor's time zone, each sorted by due date, then title); drafts and archived fill
 * `cards`, newest first.
 */
final readonly class MyCardsPage
{
    /**
     * @param list<MyCardEntry> $overdue before today
     * @param list<MyCardEntry> $today due today
     * @param list<MyCardEntry> $week due in the next 7 days
     * @param list<MyCardEntry> $later due after that
     * @param list<MyCardEntry> $noDue without a due date
     * @param list<MyCardEntry> $cards flat list of the drafts and archived slices
     */
    public function __construct(
        public string $date,
        public string $view,
        public array $overdue = [],
        public array $today = [],
        public array $week = [],
        public array $later = [],
        public array $noDue = [],
        public array $cards = [],
    ) {
    }
}
