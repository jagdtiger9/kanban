<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Application;

use App\Chat\Application\Message\Command\DeleteChatMessageCommand;
use App\Chat\Application\Message\Command\EditChatMessageCommand;
use App\Chat\Application\MessageHandler\DeleteChatMessageCommandHandler;
use App\Chat\Application\MessageHandler\EditChatMessageCommandHandler;
use App\Chat\Domain\Event\ChatMessageDeleted;
use App\Chat\Domain\Exception\ChatForbiddenException;
use App\Chat\Domain\Exception\ChatMessageNotFoundException;

final class EditAndDeleteChatMessageTest extends ChatFixture
{
    public function testAuthorEditsAndTheMessageIsMarkedEdited(): void
    {
        $message = $this->postedBy($this->bob, 'Helo');
        $this->clock->modify('+5 minutes');

        $payload = (new EditChatMessageCommandHandler($this->access, $this->messages, $this->view, $this->clock))(
            new EditChatMessageCommand($message->id()->toString(), 'Hello', $this->id($this->bob)),
        );

        self::assertSame('Hello', $payload['body']);
        self::assertSame('2026-12-30T12:05:00+00:00', $payload['editedAt']);
    }

    public function testAdminCannotEditSomeoneElsesMessage(): void
    {
        $message = $this->postedBy($this->bob, 'Hi');

        $this->expectException(ChatForbiddenException::class);

        (new EditChatMessageCommandHandler($this->access, $this->messages, $this->view, $this->clock))(
            new EditChatMessageCommand($message->id()->toString(), 'Changed', $this->id($this->alice)),
        );
    }

    public function testAuthorDeletesOwnMessage(): void
    {
        $message = $this->postedBy($this->bob, 'Oops');

        (new DeleteChatMessageCommandHandler($this->access, $this->messages))(
            new DeleteChatMessageCommand($message->id()->toString(), $this->id($this->bob)),
        );

        self::assertSame([], $this->messages->messages);
        self::assertInstanceOf(ChatMessageDeleted::class, $message->releaseEvents()[0]);
    }

    public function testAdminDeletesAnyMessage(): void
    {
        $message = $this->postedBy($this->bob, 'Spam');

        (new DeleteChatMessageCommandHandler($this->access, $this->messages))(
            new DeleteChatMessageCommand($message->id()->toString(), $this->id($this->alice)),
        );

        self::assertSame([], $this->messages->messages);
    }

    public function testMemberCannotDeleteSomeoneElsesMessage(): void
    {
        $message = $this->postedBy($this->alice, 'Rules');

        $this->expectException(ChatForbiddenException::class);

        (new DeleteChatMessageCommandHandler($this->access, $this->messages))(
            new DeleteChatMessageCommand($message->id()->toString(), $this->id($this->bob)),
        );
    }

    public function testDeletingAMissingMessageFails(): void
    {
        $this->expectException(ChatMessageNotFoundException::class);

        (new DeleteChatMessageCommandHandler($this->access, $this->messages))(
            new DeleteChatMessageCommand('00000000-0000-4000-8000-000000000000', $this->id($this->bob)),
        );
    }
}
