<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Application;

use App\Chat\Domain\Entity\ChatReadMark;
use App\Chat\Domain\Repository\ChatReadMarkRepository;
use Ramsey\Uuid\UuidInterface;

final class InMemoryChatReadMarkRepository implements ChatReadMarkRepository
{
    /** @var array<string, ChatReadMark> */
    public array $marks = [];

    public function save(ChatReadMark $mark): void
    {
        $this->marks[$mark->projectId()->toString() . '/' . $mark->userId()->toString()] = $mark;
    }

    public function findFor(UuidInterface $projectId, UuidInterface $userId): ?ChatReadMark
    {
        return $this->marks[$projectId->toString() . '/' . $userId->toString()] ?? null;
    }
}
