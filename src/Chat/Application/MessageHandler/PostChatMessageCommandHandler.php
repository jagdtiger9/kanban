<?php

declare(strict_types=1);

namespace App\Chat\Application\MessageHandler;

use App\Chat\Application\Message\Command\PostChatMessageCommand;
use App\Chat\Application\Service\ChatAccess;
use App\Chat\Application\Service\ChatFileStore;
use App\Chat\Application\Service\ChatMessageView;
use App\Chat\Domain\Entity\ChatMessage;
use App\Chat\Domain\Exception\ChatFileTooLargeException;
use App\Chat\Domain\Exception\InvalidChatMessageException;
use App\Chat\Domain\Repository\ChatMessageRepository;
use App\Chat\Domain\Repository\ChatSettingsRepository;
use Psr\Clock\ClockInterface;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class PostChatMessageCommandHandler
{
    public function __construct(
        private ChatAccess $access,
        private ChatMessageRepository $messageRepository,
        private ChatSettingsRepository $settingsRepository,
        private ChatFileStore $fileStore,
        private ChatMessageView $view,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function __invoke(PostChatMessageCommand $command): array
    {
        $projectId = Uuid::fromString($command->projectId);
        $actorId = Uuid::fromString($command->actorId);
        $this->access->requireChat($projectId, $actorId);

        $replyToId = null;
        if ($command->replyToId !== null) {
            $original = $this->messageRepository->findById(Uuid::fromString($command->replyToId));
            if ($original === null || !$original->projectId()->equals($projectId)) {
                throw new InvalidChatMessageException('The message you reply to is no longer in this chat');
            }
            $replyToId = $original->id();
        }

        if (trim($command->body) === '' && $command->file === null) {
            throw new InvalidChatMessageException('A message needs text or a file');
        }

        $messageId = Uuid::uuid4();
        $file = null;
        if ($command->file !== null) {
            $maxBytes = $this->settingsRepository->get()->maxFileBytes();
            if ((int)$command->file->getSize() > $maxBytes) {
                throw new ChatFileTooLargeException(sprintf(
                    'The file is too large (max %d MB)',
                    intdiv($maxBytes, 1024 * 1024),
                ));
            }
            $file = $this->fileStore->store($projectId, $messageId, $command->file);
        }

        $message = ChatMessage::post(
            $messageId,
            $projectId,
            $actorId,
            $command->body,
            $replyToId,
            $file,
            $this->clock->now(),
        );
        $this->messageRepository->save($message);

        return $this->view->one($message);
    }
}
