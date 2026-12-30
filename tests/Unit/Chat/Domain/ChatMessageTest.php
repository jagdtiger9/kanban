<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Domain;

use App\Chat\Domain\Entity\ChatMessage;
use App\Chat\Domain\Event\ChatMessageDeleted;
use App\Chat\Domain\Event\ChatMessageEdited;
use App\Chat\Domain\Event\ChatMessagePosted;
use App\Chat\Domain\Exception\InvalidChatMessageException;
use App\Chat\Domain\ValueObject\ChatFile;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class ChatMessageTest extends TestCase
{
    private UuidInterface $authorId;

    protected function setUp(): void
    {
        $this->authorId = Uuid::uuid4();
    }

    private function post(string $body, ?ChatFile $file = null): ChatMessage
    {
        return ChatMessage::post(
            Uuid::uuid4(),
            Uuid::uuid4(),
            $this->authorId,
            $body,
            null,
            $file,
            new \DateTimeImmutable('2026-12-30 12:00:00+00:00'),
        );
    }

    public function testPostTrimsTextAndRecordsTheEvent(): void
    {
        $message = $this->post('  hi  ');

        self::assertSame('hi', $message->body());
        self::assertTrue($message->isAuthoredBy($this->authorId));
        self::assertNull($message->editedAt());
        $events = $message->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(ChatMessagePosted::class, $events[0]);
    }

    public function testFileAloneIsAMessage(): void
    {
        $file = new ChatFile('cat.webp', 'chat/p/m.webp', 'image/webp', 1200);

        $message = $this->post('', $file);

        self::assertEquals($file, $message->file());
        self::assertTrue($message->file()?->isImage());
    }

    public function testEmptyMessageIsRejected(): void
    {
        $this->expectException(InvalidChatMessageException::class);

        $this->post(' ');
    }

    public function testTextLongerThanTheLimitIsRejected(): void
    {
        $this->expectException(InvalidChatMessageException::class);

        $this->post(str_repeat('я', ChatMessage::MAX_BODY_LENGTH + 1));
    }

    public function testTextAtTheLimitIsAccepted(): void
    {
        self::assertSame(ChatMessage::MAX_BODY_LENGTH, mb_strlen($this->post(str_repeat('я', ChatMessage::MAX_BODY_LENGTH))->body()));
    }

    public function testEditMarksTheMessageEdited(): void
    {
        $message = $this->post('helo');
        $message->releaseEvents();

        $message->edit('hello', new \DateTimeImmutable('2026-12-30 12:05:00+00:00'));

        self::assertSame('hello', $message->body());
        self::assertSame('2026-12-30T12:05:00+00:00', $message->editedAt()?->format(\DateTimeInterface::ATOM));
        self::assertInstanceOf(ChatMessageEdited::class, $message->releaseEvents()[0]);
    }

    public function testEditWithTheSameTextChangesNothing(): void
    {
        $message = $this->post('same');
        $message->releaseEvents();

        $message->edit(' same ', new \DateTimeImmutable());

        self::assertNull($message->editedAt());
        self::assertSame([], $message->releaseEvents());
    }

    public function testEditCannotEmptyATextOnlyMessage(): void
    {
        $this->expectException(InvalidChatMessageException::class);

        $this->post('text')->edit('', new \DateTimeImmutable());
    }

    public function testFileMessageMayLoseItsText(): void
    {
        $message = $this->post('caption', new ChatFile('a.pdf', 'chat/p/a.pdf', 'application/pdf', 10));

        $message->edit('', new \DateTimeImmutable());

        self::assertSame('', $message->body());
    }

    public function testDeleteCarriesTheFileKeyForCleanup(): void
    {
        $message = $this->post('', new ChatFile('a.pdf', 'chat/p/a.pdf', 'application/pdf', 10));
        $message->releaseEvents();
        $actorId = Uuid::uuid4();

        $message->delete($actorId);

        $event = $message->releaseEvents()[0];
        self::assertInstanceOf(ChatMessageDeleted::class, $event);
        self::assertSame('chat/p/a.pdf', $event->fileStorageKey);
        self::assertSame($actorId->toString(), $event->getActorId());
    }
}
