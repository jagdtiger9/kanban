<?php

declare(strict_types=1);

namespace App\User\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;

/** Run by cron: removes accounts whose owners never confirmed the email in time. */
final class PurgeUnconfirmedUsersCommand implements Command
{
}
