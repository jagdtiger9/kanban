<?php

declare(strict_types=1);

namespace App\Chat\Domain\Repository;

use App\Chat\Domain\Entity\ChatBoardSettings;
use Ramsey\Uuid\UuidInterface;

interface ChatBoardSettingsRepository
{
    public function save(ChatBoardSettings $settings): void;

    public function findByProject(UuidInterface $projectId): ?ChatBoardSettings;
}
