<?php

declare(strict_types=1);

namespace App\OAuth\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;

/** Daily cleanup (`oauth:cleanup`): old codes, revoked and expired connections. Clients stay. */
final class CleanupOAuthCommand implements Command
{
}
