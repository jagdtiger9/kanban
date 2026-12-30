<?php

declare(strict_types=1);

namespace App\Chat\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;
use App\Chat\Domain\Entity\ChatMessage;
use Symfony\Component\Validator\Constraints as Assert;

final class EditChatMessageCommand implements Command
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $messageId,
        #[Assert\Length(max: ChatMessage::MAX_BODY_LENGTH)]
        public string $body = '',
        public string $actorId = '',
    ) {
    }
}
