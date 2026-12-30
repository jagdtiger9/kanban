<?php

declare(strict_types=1);

namespace App\Chat\Application\MessageHandler;

use App\Chat\Application\Message\Query\GetChatMessagesQuery;
use App\Chat\Application\Service\ChatAccess;
use App\Chat\Application\Service\ChatMessageView;
use App\Chat\Domain\Entity\ChatMessage;
use App\Chat\Domain\Exception\ChatMessageNotFoundException;
use App\Chat\Domain\Repository\ChatMessageRepository;
use App\Chat\Domain\Repository\ChatReadMarkRepository;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class GetChatMessagesQueryHandler
{
    // messages shown above the first unread one, so it opens with some context
    private const int CONTEXT_BEFORE_UNREAD = 10;

    public function __construct(
        private ChatAccess $access,
        private ChatMessageRepository $messageRepository,
        private ChatReadMarkRepository $markRepository,
        private ChatMessageView $view,
    ) {
    }

    /**
     * @return array{
     *     messages: list<array<string, mixed>>,
     *     hasOlder: bool,
     *     hasNewer: bool,
     *     firstUnreadId: ?string,
     *     isAdmin: bool,
     * }
     */
    public function __invoke(GetChatMessagesQuery $query): array
    {
        $projectId = Uuid::fromString($query->projectId);
        $actorId = Uuid::fromString($query->actorId);
        $this->access->requireChat($projectId, $actorId);
        $limit = $query->limit;

        $firstUnread = null;
        if ($query->after !== null) {
            $messages = $this->messageRepository->findPageAfter($projectId, $this->cursor($projectId, $query->after), $limit + 1);
            $hasNewer = count($messages) > $limit;
            $messages = array_slice($messages, 0, $limit);
            $hasOlder = true;
        } elseif ($query->before !== null) {
            $messages = $this->messageRepository->findPageBefore($projectId, $this->cursor($projectId, $query->before), $limit + 1);
            $hasOlder = count($messages) > $limit;
            $messages = array_slice($messages, -$limit);
            $hasNewer = true;
        } else {
            if ($query->fromFirstUnread) {
                $since = $this->markRepository->findFor($projectId, $actorId)?->lastReadAt();
                $firstUnread = $this->messageRepository->findFirstUnread($projectId, $actorId, $since);
            }
            [$messages, $hasOlder, $hasNewer] = $this->openingPage($projectId, $firstUnread, $limit);
        }

        return [
            'messages' => $this->view->many($messages),
            'hasOlder' => $hasOlder,
            'hasNewer' => $hasNewer,
            'firstUnreadId' => $firstUnread?->id()->toString(),
            'isAdmin' => $this->access->isAdmin($projectId, $actorId),
        ];
    }

    /**
     * The newest page, or — when there are unread messages — a page that starts a little
     * before the first unread one.
     *
     * @return array{list<ChatMessage>, bool, bool}
     */
    private function openingPage(UuidInterface $projectId, ?ChatMessage $firstUnread, int $limit): array
    {
        if ($firstUnread === null) {
            $messages = $this->messageRepository->findPageBefore($projectId, null, $limit + 1);

            return [array_slice($messages, -$limit), count($messages) > $limit, false];
        }

        $context = $this->messageRepository->findPageBefore($projectId, $firstUnread, self::CONTEXT_BEFORE_UNREAD + 1);
        $hasOlder = count($context) > self::CONTEXT_BEFORE_UNREAD;
        $context = array_slice($context, -self::CONTEXT_BEFORE_UNREAD);

        $rest = $this->messageRepository->findPageAfter($projectId, $firstUnread, $limit);
        $hasNewer = count($rest) >= $limit;

        return [[...$context, $firstUnread, ...array_slice($rest, 0, $limit - 1)], $hasOlder, $hasNewer];
    }

    private function cursor(UuidInterface $projectId, string $messageId): ChatMessage
    {
        $message = $this->messageRepository->findById(Uuid::fromString($messageId));
        if ($message === null || !$message->projectId()->equals($projectId)) {
            throw new ChatMessageNotFoundException('Message not found');
        }

        return $message;
    }
}
