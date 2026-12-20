<?php

declare(strict_types=1);

namespace App\User\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;

final class UpdatePreferencesCommand implements Command
{
    public function __construct(
        public bool $notificationsKeepOpen = false,
        public string $actorId = '',
    ) {
    }
}
