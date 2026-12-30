<?php

declare(strict_types=1);

namespace App\Chat\Application\Message\Query;

use Aljerom\SymfonyBoilerplate\CQRS\Query;
use Symfony\Component\Validator\Constraints as Assert;

final class GetChatFileQuery implements Query
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $messageId,
        public string $actorId = '',
    ) {
    }
}
