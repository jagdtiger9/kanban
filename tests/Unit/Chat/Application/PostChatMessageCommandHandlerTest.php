<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Application;

use App\Chat\Application\Message\Command\PostChatMessageCommand;
use App\Chat\Application\MessageHandler\PostChatMessageCommandHandler;
use App\Chat\Domain\Entity\ChatSettings;
use App\Chat\Domain\Event\ChatMessagePosted;
use App\Chat\Domain\Exception\ChatFileTooLargeException;
use App\Chat\Domain\Exception\InvalidChatMessageException;
use App\Project\Domain\Exception\ProjectArchivedException;
use App\Project\Domain\Exception\ProjectForbiddenException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class PostChatMessageCommandHandlerTest extends ChatFixture
{
    private function handler(): PostChatMessageCommandHandler
    {
        return new PostChatMessageCommandHandler(
            $this->access,
            $this->messages,
            $this->settings,
            $this->fileStore,
            $this->view,
            $this->clock,
        );
    }

    public function testMemberPostsAMessage(): void
    {
        $payload = ($this->handler())(new PostChatMessageCommand($this->projectId(), '  Hello  ', actorId: $this->id($this->bob)));

        self::assertSame('Hello', $payload['body']);
        self::assertSame('Bob', $payload['authorName']);
        self::assertNull($payload['replyTo']);
        self::assertCount(1, $this->messages->messages);
        $message = array_values($this->messages->messages)[0];
        self::assertInstanceOf(ChatMessagePosted::class, $message->releaseEvents()[0]);
    }

    public function testOutsiderCannotPost(): void
    {
        $this->expectException(ProjectForbiddenException::class);

        ($this->handler())(new PostChatMessageCommand($this->projectId(), 'Hi', actorId: $this->id($this->eve)));
    }

    public function testArchivedBoardChatIsClosed(): void
    {
        $this->project->archive($this->alice->id());

        $this->expectException(ProjectArchivedException::class);

        ($this->handler())(new PostChatMessageCommand($this->projectId(), 'Hi', actorId: $this->id($this->bob)));
    }

    public function testEmptyMessageWithoutFileIsRejected(): void
    {
        $this->expectException(InvalidChatMessageException::class);

        ($this->handler())(new PostChatMessageCommand($this->projectId(), '   ', actorId: $this->id($this->bob)));
    }

    public function testReplyQuotesTheOriginal(): void
    {
        $original = $this->postedBy($this->alice, "Release tomorrow\nsecond line");

        $payload = ($this->handler())(new PostChatMessageCommand(
            $this->projectId(),
            'OK',
            $original->id()->toString(),
            actorId: $this->id($this->bob),
        ));

        self::assertSame(
            ['id' => $original->id()->toString(), 'deleted' => false, 'authorName' => 'Alice', 'excerpt' => 'Release tomorrow'],
            $payload['replyTo'],
        );
    }

    public function testCannotReplyToAMessageOfAnotherChat(): void
    {
        $this->expectException(InvalidChatMessageException::class);

        ($this->handler())(new PostChatMessageCommand(
            $this->projectId(),
            'OK',
            '00000000-0000-4000-8000-000000000000',
            actorId: $this->id($this->bob),
        ));
    }

    public function testFileIsStoredWithTheMessage(): void
    {
        $payload = ($this->handler())(new PostChatMessageCommand(
            $this->projectId(),
            '',
            file: $this->upload('notes.txt', 'hello'),
            actorId: $this->id($this->bob),
        ));

        self::assertSame('notes.txt', $payload['file']['name'] ?? null);
        self::assertCount(1, $this->storage->files);
        self::assertStringStartsWith('chat/' . $this->projectId() . '/', array_key_first($this->storage->files));
    }

    public function testFileAboveTheChatLimitIsRejected(): void
    {
        $settings = ChatSettings::createDefault();
        $settings->update(60, 1);
        $this->settings->save($settings);

        $this->expectException(ChatFileTooLargeException::class);

        ($this->handler())(new PostChatMessageCommand(
            $this->projectId(),
            '',
            file: $this->upload('big.txt', str_repeat('x', 1024 * 1024 + 1)),
            actorId: $this->id($this->bob),
        ));
    }

    private function upload(string $name, string $contents): UploadedFile
    {
        $path = (string)tempnam(sys_get_temp_dir(), 'chat-test-');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, 'text/plain', test: true);
    }
}
