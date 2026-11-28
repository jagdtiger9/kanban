<?php

declare(strict_types=1);

namespace App\OAuth\Application\MessageHandler;

use App\OAuth\Application\Message\Query\ListConnectionsQuery;
use App\OAuth\Domain\Repository\OAuthClientRepository;
use App\OAuth\Domain\Repository\OAuthTokenRepository;
use Psr\Clock\ClockInterface;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class ListConnectionsQueryHandler
{
    public function __construct(
        private OAuthTokenRepository $tokenRepository,
        private OAuthClientRepository $clientRepository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return list<array{id: string, clientName: string, connectedAt: string, lastUsedAt: ?string}>
     */
    public function __invoke(ListConnectionsQuery $query): array
    {
        $tokens = $this->tokenRepository->findActiveByUser(Uuid::fromString($query->actorId), $this->clock->now());
        $clients = $this->clientRepository->findByIds(array_map(static fn($token) => $token->clientId(), $tokens));

        $connections = [];
        foreach ($tokens as $token) {
            $connections[] = [
                'id' => $token->id()->toString(),
                'clientName' => ($clients[$token->clientId()->toString()] ?? null)?->name() ?? 'Unknown application',
                'connectedAt' => $token->createdAt()->format(\DateTimeInterface::ATOM),
                'lastUsedAt' => $token->lastUsedAt()?->format(\DateTimeInterface::ATOM),
            ];
        }

        return $connections;
    }
}
