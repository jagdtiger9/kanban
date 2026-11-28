<?php

declare(strict_types=1);

namespace App\Board\Application\MessageHandler;

use App\Board\Application\Message\Command\DeleteCardCommand;
use App\Board\Application\Service\CardGuard;
use App\Board\Application\Service\CardRemover;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class DeleteCardCommandHandler
{
    public function __construct(
        private CardGuard $guard,
        private CardRemover $remover,
    ) {
    }

    public function __invoke(DeleteCardCommand $command): void
    {
        $cardId = Uuid::fromString($command->cardId);
        $actorId = Uuid::fromString($command->actorId);

        $card = $this->guard->requireDeletable($cardId, $actorId);
        $this->remover->remove($card, $actorId);
    }
}
