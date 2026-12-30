<?php

declare(strict_types=1);

namespace App\Chat\Application\MessageHandler;

use App\Chat\Application\Message\Query\GetChatUnreadQuery;
use App\Chat\Application\Service\ChatAccess;
use App\Chat\Domain\Repository\ChatMessageRepository;
use App\Chat\Domain\Repository\ChatReadMarkRepository;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class GetChatUnreadQueryHandler
{
    public function __construct(
        private ChatAccess $access,
        private ChatMessageRepository $messageRepository,
        private ChatReadMarkRepository $markRepository,
    ) {
    }

    /**
     * @return array{unread: int}
     */
    public function __invoke(GetChatUnreadQuery $query): array
    {
        $projectId = Uuid::fromString($query->projectId);
        $actorId = Uuid::fromString($query->actorId);
        $this->access->requireChat($projectId, $actorId);

        $since = $this->markRepository->findFor($projectId, $actorId)?->lastReadAt();

        return ['unread' => $this->messageRepository->countUnread($projectId, $actorId, $since)];
    }
}
