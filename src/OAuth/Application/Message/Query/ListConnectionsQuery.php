<?php

declare(strict_types=1);

namespace App\OAuth\Application\Message\Query;

use Aljerom\SymfonyBoilerplate\CQRS\Query;

/** "Connected applications" of the signed-in user. */
final class ListConnectionsQuery implements Query
{
    public function __construct(
        public string $actorId = '',
    ) {
    }
}
