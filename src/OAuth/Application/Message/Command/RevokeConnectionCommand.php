<?php

declare(strict_types=1);

namespace App\OAuth\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;
use Symfony\Component\Validator\Constraints as Assert;

/** "Disconnect": the application's tokens stop working at once. */
final class RevokeConnectionCommand implements Command
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $connectionId = '',
        public string $actorId = '',
    ) {
    }
}
