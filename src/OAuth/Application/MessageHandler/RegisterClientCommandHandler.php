<?php

declare(strict_types=1);

namespace App\OAuth\Application\MessageHandler;

use App\OAuth\Application\Message\Command\RegisterClientCommand;
use App\OAuth\Domain\Entity\OAuthClient;
use App\OAuth\Domain\Repository\OAuthClientRepository;
use Psr\Clock\ClockInterface;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class RegisterClientCommandHandler
{
    public function __construct(
        private OAuthClientRepository $clientRepository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array<string, mixed> the client information response (RFC 7591 §3.2.1)
     */
    public function __invoke(RegisterClientCommand $command): array
    {
        $client = OAuthClient::register(Uuid::uuid4(), $command->clientName, $command->redirectUris, $this->clock->now());
        $this->clientRepository->save($client);

        return [
            'client_id' => $client->id()->toString(),
            'client_id_issued_at' => $client->createdAt()->getTimestamp(),
            'client_name' => $client->name(),
            'redirect_uris' => $client->redirectUris(),
            // public client whatever it asked for: no secret, PKCE instead
            'token_endpoint_auth_method' => 'none',
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
        ];
    }
}
