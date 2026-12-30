<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Application;

use App\Chat\Domain\Entity\ChatMessage;
use App\Chat\Domain\Repository\ChatMessageRepository;
use Ramsey\Uuid\UuidInterface;

final class InMemoryChatMessageRepository implements ChatMessageRepository
{
    /** @var array<string, ChatMessage> */
    public array $messages = [];

    public function save(ChatMessage $message): void
    {
        $this->messages[$message->id()->toString()] = $message;
    }

    public function remove(ChatMessage $message): void
    {
        unset($this->messages[$message->id()->toString()]);
    }

    public function findById(UuidInterface $id): ?ChatMessage
    {
        return $this->messages[$id->toString()] ?? null;
    }

    public function findByIds(array $ids): array
    {
        return array_values(array_filter(
            array_map(fn(UuidInterface $id): ?ChatMessage => $this->findById($id), $ids),
        ));
    }

    public function findPageBefore(UuidInterface $projectId, ?ChatMessage $before, int $limit): array
    {
        $older = array_filter(
            $this->ordered($projectId),
            static fn(ChatMessage $m): bool => $before === null || self::compare($m, $before) < 0,
        );

        return array_values(array_slice($older, -$limit));
    }

    public function findPageAfter(UuidInterface $projectId, ChatMessage $after, int $limit): array
    {
        $newer = array_filter(
            $this->ordered($projectId),
            static fn(ChatMessage $m): bool => self::compare($m, $after) > 0,
        );

        return array_values(array_slice($newer, 0, $limit));
    }

    public function findFirstUnread(UuidInterface $projectId, UuidInterface $userId, ?\DateTimeImmutable $since): ?ChatMessage
    {
        return $this->unread($projectId, $userId, $since)[0] ?? null;
    }

    public function countUnread(UuidInterface $projectId, UuidInterface $userId, ?\DateTimeImmutable $since): int
    {
        return count($this->unread($projectId, $userId, $since));
    }

    public function findCreatedBefore(UuidInterface $projectId, \DateTimeImmutable $before, int $limit): array
    {
        return array_values(array_slice(array_filter(
            $this->ordered($projectId),
            static fn(ChatMessage $m): bool => $m->createdAt() < $before,
        ), 0, $limit));
    }

    public function projectIdsWithMessages(): array
    {
        $ids = [];
        foreach ($this->messages as $message) {
            $ids[$message->projectId()->toString()] = $message->projectId();
        }

        return array_values($ids);
    }

    public function findSince(\DateTimeImmutable $since, ?array $projectIds, int $limit): array
    {
        $found = array_filter($this->messages, static function (ChatMessage $m) use ($since, $projectIds): bool {
            if ($m->createdAt() <= $since) {
                return false;
            }

            return $projectIds === null || array_filter(
                $projectIds,
                static fn(UuidInterface $id): bool => $id->equals($m->projectId()),
            ) !== [];
        });
        usort($found, static fn(ChatMessage $a, ChatMessage $b): int => self::compare($b, $a));

        return array_slice($found, 0, $limit);
    }

    public function allFileStorageKeys(): array
    {
        $keys = [];
        foreach ($this->messages as $message) {
            if ($message->file() !== null) {
                $keys[] = $message->file()->storageKey;
            }
        }

        return $keys;
    }

    /**
     * @return list<ChatMessage>
     */
    private function ordered(UuidInterface $projectId): array
    {
        $found = array_values(array_filter(
            $this->messages,
            static fn(ChatMessage $m): bool => $m->projectId()->equals($projectId),
        ));
        usort($found, self::compare(...));

        return $found;
    }

    /**
     * @return list<ChatMessage>
     */
    private function unread(UuidInterface $projectId, UuidInterface $userId, ?\DateTimeImmutable $since): array
    {
        return array_values(array_filter(
            $this->ordered($projectId),
            static fn(ChatMessage $m): bool => !$m->isAuthoredBy($userId) && ($since === null || $m->createdAt() > $since),
        ));
    }

    private static function compare(ChatMessage $a, ChatMessage $b): int
    {
        return [$a->createdAt(), $a->id()->toString()] <=> [$b->createdAt(), $b->id()->toString()];
    }
}
