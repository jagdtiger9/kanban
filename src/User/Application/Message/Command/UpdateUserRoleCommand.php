<?php

declare(strict_types=1);

namespace App\User\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;
use App\User\Domain\ValueObject\UserRole;
use Symfony\Component\Validator\Constraints as Assert;

final class UpdateUserRoleCommand implements Command
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $userId,
        #[Assert\NotBlank]
        #[Assert\Choice(choices: [
            UserRole::ROLE_USER->value,
            UserRole::ROLE_MODERATOR->value,
            UserRole::ROLE_ADMIN->value,
        ])]
        public string $role,
        public string $actorId = '',
    ) {
    }
}
