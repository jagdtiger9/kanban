<?php

declare(strict_types=1);

namespace App\Chat\Application\Message\Query;

use Aljerom\SymfonyBoilerplate\CQRS\Query;

final class GetChatSettingsQuery implements Query
{
    public function __construct(
        public string $actorId = '',
    ) {
    }
}
