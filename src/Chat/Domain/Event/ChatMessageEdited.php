<?php

declare(strict_types=1);

namespace App\Chat\Domain\Event;

use Aljerom\SymfonyBoilerplate\DomainEvents\DomainEventInterface;
use Aljerom\SymfonyBoilerplate\DomainEvents\DomainEventTrait;

final class ChatMessageEdited implements DomainEventInterface
{
    use DomainEventTrait;

    public function __construct(
        public string $projectId,
        public string $messageId,
        public ?string $authorId,
    ) {
        $this->initEvent($messageId, $authorId);
    }
}
