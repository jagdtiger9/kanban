<?php

declare(strict_types=1);

namespace App\Chat\Domain\Repository;

use App\Chat\Domain\Entity\ChatReadMark;
use Ramsey\Uuid\UuidInterface;

interface ChatReadMarkRepository
{
    public function save(ChatReadMark $mark): void;

    public function findFor(UuidInterface $projectId, UuidInterface $userId): ?ChatReadMark;
}
