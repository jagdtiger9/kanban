<?php

declare(strict_types=1);

namespace App\Board\Domain\Repository;

use App\Board\Domain\Entity\Comment;
use Ramsey\Uuid\UuidInterface;

interface CommentRepository
{
    public function save(Comment $comment): void;

    public function findById(UuidInterface $id): ?Comment;

    /** @return list<Comment> ordered by creation time */
    public function findByCard(UuidInterface $cardId): array;

    public function remove(Comment $comment): void;

    /** Anonymizes every comment authored by the user, in one UPDATE. */
    public function nullifyAuthor(UuidInterface $userId): void;

    /**
     * Bulk-deletes comments of the given cards without CommentDeleted events —
     * used when purging a user's draft cards, which are invisible to everyone
     * else and must not broadcast.
     *
     * @param list<UuidInterface> $cardIds
     *
     * @return int how many were deleted
     */
    public function deleteByCards(array $cardIds): int;
}
