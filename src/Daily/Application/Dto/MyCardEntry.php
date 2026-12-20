<?php

declare(strict_types=1);

namespace App\Daily\Application\Dto;

/**
 * A card of the "my cards" page and how the actor is involved in it.
 */
final readonly class MyCardEntry
{
    /**
     * @param list<'executor'|'assignee'|'creator'> $roles
     */
    public function __construct(
        public DailyCardEntry $card,
        public array $roles,
    ) {
    }
}
