<?php

declare(strict_types=1);

namespace App\Chat\Application\MessageHandler;

use App\Chat\Application\Message\Command\EditChatMessageCommand;
use App\Chat\Application\Service\ChatAccess;
use App\Chat\Application\Service\ChatMessageView;
use App\Chat\Domain\Exception\ChatForbiddenException;
use App\Chat\Domain\Exception\ChatMessageNotFoundException;
use App\Chat\Domain\Repository\ChatMessageRepository;
use Psr\Clock\ClockInterface;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class EditChatMessageCommandHandler
{
    public function __construct(
        private ChatAccess $access,
        private ChatMessageRepository $messageRepository,
        private ChatMessageView $view,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function __invoke(EditChatMessageCommand $command): array
    {
        $actorId = Uuid::fromString($command->actorId);
        $message = $this->messageRepository->findById(Uuid::fromString($command->messageId));
        if ($message === null) {
            throw new ChatMessageNotFoundException('Message not found');
        }
        $this->access->requireChat($message->projectId(), $actorId);
        if (!$message->isAuthoredBy($actorId)) {
            throw new ChatForbiddenException('Only the author can edit a message');
        }

        $message->edit($command->body, $this->clock->now());
        $this->messageRepository->save($message);

        return $this->view->one($message);
    }
}
