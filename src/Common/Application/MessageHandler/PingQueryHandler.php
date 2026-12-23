<?php

namespace App\Common\Application\MessageHandler;

use App\Common\Application\Message\Query\PingQuery;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class PingQueryHandler
{
    /** @return array{status: string, service: string, time: string} */
    public function __invoke(PingQuery $query): array
    {
        return [
            'status' => 'ok',
            'service' => 'kanban-api',
            'time' => (new \DateTimeImmutable())->format(DATE_ATOM),
        ];
    }
}
