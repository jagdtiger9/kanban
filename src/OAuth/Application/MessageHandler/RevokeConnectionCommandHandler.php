<?php

declare(strict_types=1);

namespace App\OAuth\Application\MessageHandler;

use App\OAuth\Application\Message\Command\RevokeConnectionCommand;
use App\OAuth\Domain\Exception\ConnectionNotFoundException;
use App\OAuth\Domain\Repository\OAuthTokenRepository;
use Psr\Clock\ClockInterface;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class RevokeConnectionCommandHandler
{
    public function __construct(
        private OAuthTokenRepository $tokenRepository,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(RevokeConnectionCommand $command): void
    {
        $token = $this->tokenRepository->findById(Uuid::fromString($command->connectionId));
        // someone else's connection looks the same as a missing one
        if ($token === null || !$token->userId()->equals(Uuid::fromString($command->actorId))) {
            throw new ConnectionNotFoundException('Connection not found');
        }
        $token->revoke($this->clock->now());
        $this->tokenRepository->save($token);
    }
}
