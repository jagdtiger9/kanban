<?php

declare(strict_types=1);

namespace App\Presence\Application\MessageHandler;

use App\Board\Application\Service\RealtimeToken;
use App\Board\Application\Service\RealtimeTokenIssuerInterface;
use App\Presence\Application\Message\Query\GetOnlinePresenceTokenQuery;
use App\Presence\Application\Service\OnlineChannel;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class GetOnlinePresenceTokenQueryHandler
{
    public function __construct(
        private RealtimeTokenIssuerInterface $issuer,
    ) {
    }

    public function __invoke(GetOnlinePresenceTokenQuery $query): RealtimeToken
    {
        return $this->issuer->issue(Uuid::fromString($query->actorId), OnlineChannel::CHANNEL);
    }
}
