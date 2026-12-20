<?php

declare(strict_types=1);

namespace App\Board\Domain\Repository;

use App\Board\Domain\Entity\Card;
use Ramsey\Uuid\UuidInterface;

interface CardRepository
{
    public function save(Card $card): void;

    public function remove(Card $card): void;

    public function findById(UuidInterface $id): ?Card;

    /** @return list<Card> ordered by position */
    public function findByColumn(UuidInterface $columnId): array;

    /**
     * Active cards (neither archived nor completed) in the given columns,
     * with assignees fetched eagerly.
     *
     * @param list<UuidInterface> $columnIds
     *
     * @return list<Card> ordered by position
     */
    public function findActiveByColumns(array $columnIds, bool $recurringOnly = false): array;

    public function countByColumn(UuidInterface $columnId): int;

    /** @return list<Card> where the user is an assignee, any state */
    public function findByAssignee(UuidInterface $userId): array;

    /** Anonymizes every card created by the user, in one UPDATE. */
    public function nullifyCreator(UuidInterface $userId): void;

    /** @return list<Card> the user's unpublished cards, any state */
    public function findDraftsByCreator(UuidInterface $userId): array;

    /**
     * Archived cards in the given columns where the user is the executor, an assignee or
     * the creator, most recently archived first.
     *
     * @param list<UuidInterface> $columnIds
     *
     * @return list<Card>
     */
    public function findArchivedInvolving(UuidInterface $userId, array $columnIds, int $limit): array;
}
