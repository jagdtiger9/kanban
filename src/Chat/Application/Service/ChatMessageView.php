<?php

declare(strict_types=1);

namespace App\Chat\Application\Service;

use App\Chat\Domain\Entity\ChatMessage;
use App\Chat\Domain\Repository\ChatMessageRepository;
use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;
use Ramsey\Uuid\UuidInterface;

/**
 * Messages as the API and MCP show them. The author is resolved here, not from the board
 * members, because the messages of a member who left the board stay with their name.
 *
 * @phpstan-type ChatMessagePayload array{
 *     id: string,
 *     projectId: string,
 *     authorId: ?string,
 *     authorName: ?string,
 *     authorAvatarVersion: ?string,
 *     authorAvatarColor: ?string,
 *     body: string,
 *     replyTo: ?array{id: string, deleted: bool, authorName: ?string, excerpt: string},
 *     file: ?array{name: string, mimeType: string, sizeBytes: int, isImage: bool},
 *     createdAt: string,
 *     editedAt: ?string,
 * }
 */
final class ChatMessageView
{
    private const int EXCERPT_LENGTH = 120;

    public function __construct(
        private ChatMessageRepository $messageRepository,
        private UserRepository $userRepository,
    ) {
    }

    /**
     * @return ChatMessagePayload
     */
    public function one(ChatMessage $message): array
    {
        return $this->many([$message])[0];
    }

    /**
     * @param list<ChatMessage> $messages
     *
     * @return list<ChatMessagePayload>
     */
    public function many(array $messages): array
    {
        $quoted = $this->quotedMessages($messages);
        $users = $this->users([...$messages, ...array_values($quoted)]);

        return array_map(
            fn(ChatMessage $message): array => $this->payload($message, $quoted, $users),
            $messages,
        );
    }

    /**
     * @param array<string, ChatMessage> $quoted
     * @param array<string, User> $users
     *
     * @return ChatMessagePayload
     */
    private function payload(ChatMessage $message, array $quoted, array $users): array
    {
        $author = $this->user($message->authorId(), $users);
        $file = $message->file();

        return [
            'id' => $message->id()->toString(),
            'projectId' => $message->projectId()->toString(),
            'authorId' => $message->authorId()?->toString(),
            'authorName' => $author?->displayName(),
            'authorAvatarVersion' => $author?->avatarVersion(),
            'authorAvatarColor' => $author?->avatarColor(),
            'body' => $message->body(),
            'replyTo' => $this->replyTo($message->replyToId(), $quoted, $users),
            'file' => $file === null ? null : [
                'name' => $file->name,
                'mimeType' => $file->mimeType,
                'sizeBytes' => $file->sizeBytes,
                'isImage' => $file->isImage(),
            ],
            'createdAt' => $message->createdAt()->format(\DateTimeInterface::ATOM),
            'editedAt' => $message->editedAt()?->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param array<string, ChatMessage> $quoted
     * @param array<string, User> $users
     *
     * @return ?array{id: string, deleted: bool, authorName: ?string, excerpt: string}
     */
    private function replyTo(?UuidInterface $replyToId, array $quoted, array $users): ?array
    {
        if ($replyToId === null) {
            return null;
        }

        $original = $quoted[$replyToId->toString()] ?? null;
        if ($original === null) {
            return ['id' => $replyToId->toString(), 'deleted' => true, 'authorName' => null, 'excerpt' => ''];
        }

        return [
            'id' => $replyToId->toString(),
            'deleted' => false,
            'authorName' => $this->user($original->authorId(), $users)?->displayName(),
            'excerpt' => $this->excerpt($original),
        ];
    }

    private function excerpt(ChatMessage $message): string
    {
        $firstLine = trim(strtok($message->body(), "\n") ?: '');
        if ($firstLine === '') {
            return $message->file()->name ?? '';
        }

        return mb_strlen($firstLine) > self::EXCERPT_LENGTH
            ? mb_substr($firstLine, 0, self::EXCERPT_LENGTH) . '…'
            : $firstLine;
    }

    /**
     * @param list<ChatMessage> $messages
     *
     * @return array<string, ChatMessage>
     */
    private function quotedMessages(array $messages): array
    {
        $ids = [];
        foreach ($messages as $message) {
            $replyToId = $message->replyToId();
            if ($replyToId !== null) {
                $ids[$replyToId->toString()] = $replyToId;
            }
        }

        $quoted = [];
        foreach ($this->messageRepository->findByIds(array_values($ids)) as $original) {
            $quoted[$original->id()->toString()] = $original;
        }

        return $quoted;
    }

    /**
     * @param list<ChatMessage> $messages
     *
     * @return array<string, User>
     */
    private function users(array $messages): array
    {
        $users = [];
        foreach ($messages as $message) {
            $authorId = $message->authorId();
            if ($authorId === null || isset($users[$authorId->toString()])) {
                continue;
            }
            $user = $this->userRepository->findById($authorId);
            if ($user !== null) {
                $users[$authorId->toString()] = $user;
            }
        }

        return $users;
    }

    /**
     * @param array<string, User> $users
     */
    private function user(?UuidInterface $userId, array $users): ?User
    {
        return $userId === null ? null : $users[$userId->toString()] ?? null;
    }
}
