<?php

declare(strict_types=1);

namespace App\Chat\Domain\Repository;

use App\Chat\Domain\Entity\ChatMessage;
use Ramsey\Uuid\UuidInterface;

interface ChatMessageRepository
{
    public function save(ChatMessage $message): void;

    public function remove(ChatMessage $message): void;

    public function findById(UuidInterface $id): ?ChatMessage;

    /**
     * @param list<UuidInterface> $ids
     *
     * @return list<ChatMessage>
     */
    public function findByIds(array $ids): array;

    /**
     * The newest messages older than $before (all, when null), oldest first.
     *
     * @return list<ChatMessage>
     */
    public function findPageBefore(UuidInterface $projectId, ?ChatMessage $before, int $limit): array;

    /**
     * Messages newer than $after, oldest first.
     *
     * @return list<ChatMessage>
     */
    public function findPageAfter(UuidInterface $projectId, ChatMessage $after, int $limit): array;

    /** The first message after $since by someone else than $userId. */
    public function findFirstUnread(UuidInterface $projectId, UuidInterface $userId, ?\DateTimeImmutable $since): ?ChatMessage;

    public function countUnread(UuidInterface $projectId, UuidInterface $userId, ?\DateTimeImmutable $since): int;

    /**
     * @return list<ChatMessage>
     */
    public function findCreatedBefore(UuidInterface $projectId, \DateTimeImmutable $before, int $limit): array;

    /**
     * @return list<UuidInterface>
     */
    public function projectIdsWithMessages(): array;

    /**
     * Messages created after $since in the given projects (all projects, when null), newest first.
     *
     * @param list<UuidInterface>|null $projectIds
     *
     * @return list<ChatMessage>
     */
    public function findSince(\DateTimeImmutable $since, ?array $projectIds, int $limit): array;

    /**
     * @return list<string>
     */
    public function allFileStorageKeys(): array;
}
