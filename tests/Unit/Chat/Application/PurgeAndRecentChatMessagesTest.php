<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Application;

use App\Chat\Application\Message\Command\PurgeExpiredChatMessagesCommand;
use App\Chat\Application\Message\Query\ListRecentChatMessagesQuery;
use App\Chat\Application\MessageHandler\ChatFileCleanupHandler;
use App\Chat\Application\MessageHandler\ListRecentChatMessagesQueryHandler;
use App\Chat\Application\MessageHandler\PurgeExpiredChatMessagesCommandHandler;
use App\Chat\Domain\Entity\ChatBoardSettings;
use App\Chat\Domain\Entity\ChatMessage;
use App\Chat\Domain\Event\ChatMessageDeleted;
use App\Chat\Domain\ValueObject\ChatFile;
use Ramsey\Uuid\Uuid;

final class PurgeAndRecentChatMessagesTest extends ChatFixture
{
    public function testPurgeRemovesMessagesOlderThanTheBoardRetention(): void
    {
        $this->boardSettings->save(ChatBoardSettings::create($this->project->id(), 7, 60));
        $old = $this->postedBy($this->bob, 'old', '2026-12-20 12:00:00+00:00');
        $this->postedBy($this->bob, 'fresh', '2026-12-25 12:00:00+00:00');

        $removed = (new PurgeExpiredChatMessagesCommandHandler($this->messages, $this->boardSettings, $this->settings, $this->clock))(
            new PurgeExpiredChatMessagesCommand(),
        );

        self::assertSame(1, $removed);
        self::assertNull($this->messages->findById($old->id()));
        self::assertCount(1, $this->messages->messages);
    }

    public function testDeletedMessageFileIsRemovedFromStorage(): void
    {
        $this->storage->write('chat/p/m.txt', 'x');
        $message = ChatMessage::post(
            Uuid::uuid4(),
            $this->project->id(),
            $this->bob->id(),
            '',
            null,
            new ChatFile('m.txt', 'chat/p/m.txt', 'text/plain', 1),
            $this->clock->now(),
        );
        $message->releaseEvents();
        $message->delete($this->bob->id());
        $event = $message->releaseEvents()[0];
        self::assertInstanceOf(ChatMessageDeleted::class, $event);

        (new ChatFileCleanupHandler($this->storage))($event);

        self::assertSame([], $this->storage->files);
    }

    public function testRecentMessagesCoverOnlyTheActorsActiveBoards(): void
    {
        $this->postedBy($this->alice, 'news', '2026-12-30 11:00:00+00:00');
        $foreign = ChatMessage::post(
            Uuid::uuid4(),
            $this->otherProject->id(),
            $this->eve->id(),
            'elsewhere',
            null,
            null,
            new \DateTimeImmutable('2026-12-30 11:00:00+00:00'),
        );
        $this->messages->save($foreign);

        $handler = new ListRecentChatMessagesQueryHandler(
            $this->messages,
            $this->projectRepository,
            $this->userRepository,
            $this->view,
            $this->clock,
        );

        $recent = $handler(new ListRecentChatMessagesQuery($this->id($this->bob)));
        self::assertSame(['news'], array_column($recent, 'body'));
        self::assertSame('Kanban', $recent[0]['projectName']);

        self::assertSame([], $handler(new ListRecentChatMessagesQuery($this->id($this->eve))));
    }
}
