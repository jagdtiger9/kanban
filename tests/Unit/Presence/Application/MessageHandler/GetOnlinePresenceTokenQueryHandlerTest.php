<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presence\Application\MessageHandler;

use App\Board\Application\Service\RealtimeToken;
use App\Board\Application\Service\RealtimeTokenIssuerInterface;
use App\Presence\Application\Message\Query\GetOnlinePresenceTokenQuery;
use App\Presence\Application\MessageHandler\GetOnlinePresenceTokenQueryHandler;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class GetOnlinePresenceTokenQueryHandlerTest extends TestCase
{
    public function testIssuesTokenForTheServiceWideOnlineChannel(): void
    {
        $userId = Uuid::uuid4();
        $token = new RealtimeToken('ws://centrifugo', 'app:online', 'token', 'sub-token', 123);
        $issuer = $this->createMock(RealtimeTokenIssuerInterface::class);
        $issuer->expects($this->once())
            ->method('issue')
            ->with(
                $this->callback(static fn(UuidInterface $id): bool => $id->equals($userId)),
                'app:online',
            )
            ->willReturn($token);

        $result = new GetOnlinePresenceTokenQueryHandler($issuer)(new GetOnlinePresenceTokenQuery((string)$userId));

        self::assertSame($token, $result);
    }
}
