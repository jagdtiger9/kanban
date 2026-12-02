<?php

declare(strict_types=1);

namespace App\Board\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;
use Symfony\Component\Validator\Constraints as Assert;

final class SetColumnDailySettingCommand implements Command
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $columnId,
        #[Assert\Choice(choices: ['all', 'assigned'])]
        public ?string $dailyTasks = null,
        public string $actorId = '',
    ) {
    }
}
