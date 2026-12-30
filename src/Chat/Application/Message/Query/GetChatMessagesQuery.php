<?php

declare(strict_types=1);

namespace App\Chat\Application\Message\Query;

use Aljerom\SymfonyBoilerplate\CQRS\Query;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A page of the feed: the newest messages (no cursor), older ones (before) or newer ones
 * (after). Without a cursor the page starts at the first unread message when there is one,
 * unless fromFirstUnread is off (MCP reads the newest messages).
 */
final class GetChatMessagesQuery implements Query
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $projectId,
        #[Assert\Uuid]
        public ?string $before = null,
        #[Assert\Uuid]
        public ?string $after = null,
        #[Assert\Range(min: 1, max: 100)]
        public int $limit = 50,
        public bool $fromFirstUnread = true,
        public string $actorId = '',
    ) {
    }
}
