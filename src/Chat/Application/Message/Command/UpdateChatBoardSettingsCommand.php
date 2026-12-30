<?php

declare(strict_types=1);

namespace App\Chat\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;
use App\Chat\Domain\Entity\ChatSettings;
use Symfony\Component\Validator\Constraints as Assert;

final class UpdateChatBoardSettingsCommand implements Command
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $projectId,
        #[Assert\NotNull]
        #[Assert\Range(min: 1, max: ChatSettings::MAX_RETENTION_DAYS_LIMIT)]
        public ?int $retentionDays = null,
        public string $actorId = '',
    ) {
    }
}
