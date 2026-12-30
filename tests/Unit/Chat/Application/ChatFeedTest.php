<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Application;

use App\Chat\Application\Message\Command\MarkChatReadCommand;
use App\Chat\Application\Message\Query\GetChatMessagesQuery;
use App\Chat\Application\Message\Query\GetChatUnreadQuery;
use App\Chat\Application\MessageHandler\GetChatMessagesQueryHandler;
use App\Chat\Application\MessageHandler\GetChatUnreadQueryHandler;
use App\Chat\Application\MessageHandler\MarkChatReadCommandHandler;
use App\Chat\Domain\Entity\ChatMessage;

final class ChatFeedTest extends ChatFixture
{
    private function feed(GetChatMessagesQuery $query): array
    {
        return (new GetChatMessagesQueryHandler($this->access, $this->messages, $this->marks, $this->view))($query);
    }

    private function unread(string $userId): int
    {
        return (new GetChatUnreadQueryHandler($this->access, $this->messages, $this->marks))(
            new GetChatUnreadQuery($this->projectId(), $userId),
        )['unread'];
    }

    private function markRead(string $userId): void
    {
        (new MarkChatReadCommandHandler($this->access, $this->marks, $this->clock))(
            new MarkChatReadCommand($this->projectId(), $userId),
        );
    }

    /**
     * @return list<ChatMessage>
     */
    private function postMany(int $count, string $from = '2026-12-30 10:00:00'): array
    {
        $posted = [];
        for ($i = 0; $i < $count; ++$i) {
            $posted[] = $this->postedBy($this->alice, 'm' . $i, (new \DateTimeImmutable($from))->modify("+$i minutes")->format(\DateTimeInterface::ATOM));
        }

        return $posted;
    }

    public function testOwnMessagesAreNotUnread(): void
    {
        $this->postMany(3);

        self::assertSame(3, $this->unread($this->id($this->bob)));
        self::assertSame(0, $this->unread($this->id($this->alice)));
    }

    public function testMarkingReadClearsTheBadge(): void
    {
        $this->postMany(3);
        $this->markRead($this->id($this->bob));

        self::assertSame(0, $this->unread($this->id($this->bob)));

        $this->postedBy($this->alice, 'later', '2026-12-30 13:00:00+00:00');
        self::assertSame(1, $this->unread($this->id($this->bob)));
    }

    public function testOpeningPageStartsShortlyBeforeTheFirstUnread(): void
    {
        $posted = $this->postMany(30);
        // Bob read everything up to message 19
        $this->clock->modify('2026-12-30 10:19:30');
        $this->markRead($this->id($this->bob));

        $page = $this->feed(new GetChatMessagesQuery($this->projectId(), limit: 50, actorId: $this->id($this->bob)));

        self::assertSame($posted[20]->id()->toString(), $page['firstUnreadId']);
        self::assertSame('m10', $page['messages'][0]['body']);
        self::assertSame('m29', $page['messages'][array_key_last($page['messages'])]['body']);
        self::assertTrue($page['hasOlder']);
        self::assertFalse($page['hasNewer']);
    }

    public function testWithoutUnreadTheNewestPageIsShown(): void
    {
        $this->postMany(5);

        $page = $this->feed(new GetChatMessagesQuery($this->projectId(), limit: 3, actorId: $this->id($this->alice)));

        self::assertNull($page['firstUnreadId']);
        self::assertSame(['m2', 'm3', 'm4'], array_column($page['messages'], 'body'));
        self::assertTrue($page['hasOlder']);
        self::assertTrue($page['isAdmin']);
    }

    public function testOlderPagesLoadBeforeACursor(): void
    {
        $posted = $this->postMany(5);

        $page = $this->feed(new GetChatMessagesQuery(
            $this->projectId(),
            before: $posted[2]->id()->toString(),
            limit: 10,
            actorId: $this->id($this->alice),
        ));

        self::assertSame(['m0', 'm1'], array_column($page['messages'], 'body'));
        self::assertFalse($page['hasOlder']);
    }

    public function testNewerPagesLoadAfterACursor(): void
    {
        $posted = $this->postMany(5);

        $page = $this->feed(new GetChatMessagesQuery(
            $this->projectId(),
            after: $posted[2]->id()->toString(),
            limit: 1,
            actorId: $this->id($this->bob),
        ));

        self::assertSame(['m3'], array_column($page['messages'], 'body'));
        self::assertTrue($page['hasNewer']);
        self::assertFalse($page['isAdmin']);
    }

    public function testReplyToADeletedMessageSaysSo(): void
    {
        $original = $this->postedBy($this->alice, 'gone', '2026-12-30 10:00:00+00:00');
        $this->postedBy($this->bob, 'answer', '2026-12-30 10:01:00+00:00', $original);
        $this->messages->remove($original);

        $page = $this->feed(new GetChatMessagesQuery($this->projectId(), fromFirstUnread: false, actorId: $this->id($this->bob)));

        self::assertTrue($page['messages'][0]['replyTo']['deleted'] ?? false);
    }
}
