<?php

declare(strict_types=1);

namespace App\Chat\Application\MessageHandler;

use App\Chat\Application\Message\Command\DeleteChatMessageCommand;
use App\Chat\Application\Service\ChatAccess;
use App\Chat\Domain\Exception\ChatForbiddenException;
use App\Chat\Domain\Exception\ChatMessageNotFoundException;
use App\Chat\Domain\Repository\ChatMessageRepository;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class DeleteChatMessageCommandHandler
{
    public function __construct(
        private ChatAccess $access,
        private ChatMessageRepository $messageRepository,
    ) {
    }

    public function __invoke(DeleteChatMessageCommand $command): void
    {
        $actorId = Uuid::fromString($command->actorId);
        $message = $this->messageRepository->findById(Uuid::fromString($command->messageId));
        if ($message === null) {
            throw new ChatMessageNotFoundException('Message not found');
        }
        $this->access->requireChat($message->projectId(), $actorId);
        if (!$message->isAuthoredBy($actorId) && !$this->access->isAdmin($message->projectId(), $actorId)) {
            throw new ChatForbiddenException('Only the author or a board admin can delete a message');
        }

        $message->delete($actorId);
        $this->messageRepository->remove($message);
    }
}
