<?php

declare(strict_types=1);

namespace App\Board\Application\MessageHandler;

use App\Board\Application\Message\Command\PurgeColumnCardsCommand;
use App\Board\Application\Service\CardGuard;
use App\Board\Application\Service\CardRemover;
use App\Board\Domain\Repository\CardRepository;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class PurgeColumnCardsCommandHandler
{
    public function __construct(
        private CardGuard $guard,
        private CardRemover $remover,
        private CardRepository $cardRepository,
    ) {
    }

    public function __invoke(PurgeColumnCardsCommand $command): void
    {
        $actorId = Uuid::fromString($command->actorId);

        $column = $this->guard->requirePurgeableStickerColumn(Uuid::fromString($command->columnId), $actorId);

        foreach ($this->cardRepository->findByColumn($column->id()) as $card) {
            $this->remover->remove($card, $actorId);
        }
    }
}
