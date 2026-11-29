<?php

declare(strict_types=1);

namespace App\UserEvent\Application\MessageHandler;

use App\UserEvent\Application\Message\Command\MarkUserEventSeenCommand;
use App\UserEvent\Domain\Repository\UserEventRepository;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class MarkUserEventSeenCommandHandler
{
    public function __construct(
        private UserEventRepository $events,
    ) {
    }

    public function __invoke(MarkUserEventSeenCommand $command): void
    {
        $this->events->markSeen(
            Uuid::fromString($command->actorId),
            Uuid::fromString($command->eventId),
            new \DateTimeImmutable(),
        );
    }
}
