<?php

declare(strict_types=1);

namespace App\User\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A global admin adds a user by hand: no confirmation email, the account is confirmed at once.
 */
final class CreateUserCommand implements Command
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Email]
        public string $email = '',
        #[Assert\NotBlank]
        #[Assert\Length(min: 6, max: 100)]
        public string $password = '',
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 100, normalizer: 'trim')]
        public string $displayName = '',
        public string $actorId = '',
    ) {
    }
}
