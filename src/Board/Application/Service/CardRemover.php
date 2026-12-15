<?php

declare(strict_types=1);

namespace App\Board\Application\Service;

use App\Board\Domain\Entity\Card;
use App\Board\Domain\Repository\AttachmentRepository;
use App\Board\Domain\Repository\CardRepository;
use Ramsey\Uuid\UuidInterface;

final class CardRemover
{
    public function __construct(
        private CardRepository $cardRepository,
        private AttachmentRepository $attachmentRepository,
    ) {
    }

    public function remove(Card $card, ?UuidInterface $actorId): void
    {
        foreach ($this->attachmentRepository->findByCard($card->id()) as $attachment) {
            $attachment->remove($actorId);
            $this->attachmentRepository->remove($attachment);
        }

        $card->delete($actorId);
        $this->cardRepository->remove($card);
    }
}
