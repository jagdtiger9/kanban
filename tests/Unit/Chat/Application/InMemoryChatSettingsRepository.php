<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Application;

use App\Chat\Domain\Entity\ChatSettings;
use App\Chat\Domain\Repository\ChatSettingsRepository;

final class InMemoryChatSettingsRepository implements ChatSettingsRepository
{
    public ?ChatSettings $settings = null;

    public function get(): ChatSettings
    {
        return $this->settings ?? ChatSettings::createDefault();
    }

    public function save(ChatSettings $settings): void
    {
        $this->settings = $settings;
    }
}
