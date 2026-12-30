<?php

declare(strict_types=1);

namespace App\Chat\Application\MessageHandler;

use App\Chat\Application\Message\Command\MarkChatReadCommand;
use App\Chat\Application\Service\ChatAccess;
use App\Chat\Domain\Entity\ChatReadMark;
use App\Chat\Domain\Repository\ChatReadMarkRepository;
use Psr\Clock\ClockInterface;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class MarkChatReadCommandHandler
{
    public function __construct(
        private ChatAccess $access,
        private ChatReadMarkRepository $markRepository,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(MarkChatReadCommand $command): void
    {
        $projectId = Uuid::fromString($command->projectId);
        $actorId = Uuid::fromString($command->actorId);
        $this->access->requireChat($projectId, $actorId);

        $now = $this->clock->now();
        $mark = $this->markRepository->findFor($projectId, $actorId);
        if ($mark === null) {
            $mark = ChatReadMark::create(Uuid::uuid4(), $projectId, $actorId, $now);
        } else {
            $mark->markReadUntil($now);
        }
        $this->markRepository->save($mark);
    }
}
