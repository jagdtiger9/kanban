<?php

declare(strict_types=1);

namespace App\User\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;
use Symfony\Component\Validator\Constraints as Assert;

#[Assert\Expression(
    "this.dndMode !== 'window' || (this.dndFrom !== null && this.dndTo !== null && this.dndFrom !== this.dndTo)",
    message: 'A DND window needs two different times',
)]
final class UpdateNotificationSettingsCommand implements Command
{
    public function __construct(
        #[Assert\Timezone]
        public ?string $timezone = null,
        #[Assert\Choice(choices: ['off', 'window', 'always_on'])]
        public ?string $dndMode = null,
        #[Assert\Regex('/^([01]\d|2[0-3]):[0-5]\d$/')]
        public ?string $dndFrom = null,
        #[Assert\Regex('/^([01]\d|2[0-3]):[0-5]\d$/')]
        public ?string $dndTo = null,
        public string $actorId = '',
    ) {
    }
}
