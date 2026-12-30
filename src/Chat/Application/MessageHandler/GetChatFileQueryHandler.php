<?php

declare(strict_types=1);

namespace App\Chat\Application\MessageHandler;

use App\Chat\Application\Message\Query\GetChatFileQuery;
use App\Chat\Application\Service\ChatAccess;
use App\Chat\Domain\Exception\ChatMessageNotFoundException;
use App\Chat\Domain\Repository\ChatMessageRepository;
use App\Chat\Domain\ValueObject\ChatFile;
use App\Shared\Application\Storage\FileStorage;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class GetChatFileQueryHandler
{
    public function __construct(
        private ChatAccess $access,
        private ChatMessageRepository $messageRepository,
        private FileStorage $storage,
    ) {
    }

    /**
     * @return array{file: ChatFile, stream: resource}
     */
    public function __invoke(GetChatFileQuery $query): array
    {
        $message = $this->messageRepository->findById(Uuid::fromString($query->messageId));
        $file = $message?->file();
        if ($message === null || $file === null) {
            throw new ChatMessageNotFoundException('File not found');
        }
        $this->access->requireChat($message->projectId(), Uuid::fromString($query->actorId));

        return ['file' => $file, 'stream' => $this->storage->open($file->storageKey)];
    }
}
