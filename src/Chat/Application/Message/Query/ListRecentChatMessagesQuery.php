<?php

declare(strict_types=1);

namespace App\Chat\Application\Message\Query;

use Aljerom\SymfonyBoilerplate\CQRS\Query;

/**
 * Chat messages of the actor's active boards since a moment (empty: the last 24 hours),
 * for the MCP whats_new tool.
 */
final class ListRecentChatMessagesQuery implements Query
{
    public function __construct(
        public string $actorId,
        public string $since = '',
    ) {
    }
}
