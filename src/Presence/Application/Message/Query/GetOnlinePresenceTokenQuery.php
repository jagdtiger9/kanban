<?php

declare(strict_types=1);

namespace App\Presence\Application\Message\Query;

use Aljerom\SymfonyBoilerplate\CQRS\Query;

final class GetOnlinePresenceTokenQuery implements Query
{
    public function __construct(
        public string $actorId = '',
    ) {
    }
}
