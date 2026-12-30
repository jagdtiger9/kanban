<?php

declare(strict_types=1);

namespace App\Chat\Application\MessageHandler;

use App\Chat\Domain\Event\ChatMessageDeleted;
use App\Shared\Application\Storage\FileStorage;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class ChatFileCleanupHandler
{
    public function __construct(private FileStorage $storage)
    {
    }

    public function __invoke(ChatMessageDeleted $event): void
    {
        if ($event->fileStorageKey !== null) {
            $this->storage->delete($event->fileStorageKey);
        }
    }
}
