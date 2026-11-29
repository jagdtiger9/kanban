<?php

declare(strict_types=1);

namespace App\UserEvent\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;
use Symfony\Component\Validator\Constraints as Assert;

final class MarkUserEventSeenCommand implements Command
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $eventId,
        public string $actorId = '',
    ) {
    }
}
