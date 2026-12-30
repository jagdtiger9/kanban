<?php

declare(strict_types=1);

namespace App\Chat\Domain\Repository;

use App\Chat\Domain\Entity\ChatSettings;

interface ChatSettingsRepository
{
    public function get(): ChatSettings;

    public function save(ChatSettings $settings): void;
}
