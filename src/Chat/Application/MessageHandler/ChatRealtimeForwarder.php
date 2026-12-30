<?php

declare(strict_types=1);

namespace App\Chat\Application\MessageHandler;

use App\Board\Application\Service\BoardChannelResolver;
use App\Board\Application\Service\RealtimeNotifierInterface;
use App\Chat\Domain\Event\ChatMessageDeleted;
use App\Chat\Domain\Event\ChatMessageEdited;
use App\Chat\Domain\Event\ChatMessagePosted;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Chat events go to the board channel: an open chat reloads, a closed one updates its badge.
 */
final class ChatRealtimeForwarder
{
    public function __construct(
        private BoardChannelResolver $channels,
        private RealtimeNotifierInterface $notifier,
    ) {
    }

    #[AsMessageHandler]
    public function onPosted(ChatMessagePosted $event): void
    {
        $this->notify($event->projectId, 'chat.message_posted', $event->authorId);
    }

    #[AsMessageHandler]
    public function onEdited(ChatMessageEdited $event): void
    {
        $this->notify($event->projectId, 'chat.message_edited', $event->authorId);
    }

    #[AsMessageHandler]
    public function onDeleted(ChatMessageDeleted $event): void
    {
        $this->notify($event->projectId, 'chat.message_deleted', $event->getActorId());
    }

    private function notify(string $projectId, string $event, ?string $actorId): void
    {
        $this->notifier->notify($this->channels->forProject($projectId), $event, $actorId);
    }
}
