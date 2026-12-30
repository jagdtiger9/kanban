<?php

declare(strict_types=1);

namespace App\Chat\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;
use Symfony\Component\Validator\Constraints as Assert;

final class DeleteChatMessageCommand implements Command
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $messageId,
        public string $actorId = '',
    ) {
    }
}
