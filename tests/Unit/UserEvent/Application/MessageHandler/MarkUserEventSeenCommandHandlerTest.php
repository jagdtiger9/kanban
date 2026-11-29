<?php

declare(strict_types=1);

namespace App\Tests\Unit\UserEvent\Application\MessageHandler;

use App\UserEvent\Application\Message\Command\MarkUserEventSeenCommand;
use App\UserEvent\Application\MessageHandler\MarkUserEventSeenCommandHandler;
use App\UserEvent\Domain\Repository\UserEventRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class MarkUserEventSeenCommandHandlerTest extends TestCase
{
    public function testMarksTheActorsOwnEventSeen(): void
    {
        $userId = Uuid::uuid4();
        $eventId = Uuid::uuid4();
        $events = $this->createMock(UserEventRepository::class);
        $events->expects($this->once())
            ->method('markSeen')
            ->with(
                $this->callback(static fn(UuidInterface $id): bool => $id->equals($userId)),
                $this->callback(static fn(UuidInterface $id): bool => $id->equals($eventId)),
                $this->isInstanceOf(\DateTimeImmutable::class),
            );

        new MarkUserEventSeenCommandHandler($events)(
            new MarkUserEventSeenCommand((string)$eventId, (string)$userId)
        );
    }
}
