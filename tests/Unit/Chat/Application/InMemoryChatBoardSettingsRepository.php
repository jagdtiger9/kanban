<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Application;

use App\Chat\Domain\Entity\ChatBoardSettings;
use App\Chat\Domain\Repository\ChatBoardSettingsRepository;
use Ramsey\Uuid\UuidInterface;

final class InMemoryChatBoardSettingsRepository implements ChatBoardSettingsRepository
{
    /** @var array<string, ChatBoardSettings> */
    public array $settings = [];

    public function save(ChatBoardSettings $settings): void
    {
        $this->settings[$settings->projectId()->toString()] = $settings;
    }

    public function findByProject(UuidInterface $projectId): ?ChatBoardSettings
    {
        return $this->settings[$projectId->toString()] ?? null;
    }
}
