<?php

declare(strict_types=1);

namespace App\Daily\Application\Message\Query;

use Aljerom\SymfonyBoilerplate\CQRS\Query;

final class GetDailyQuery implements Query
{
    public function __construct(
        public string $actorId,
    ) {
    }
}
