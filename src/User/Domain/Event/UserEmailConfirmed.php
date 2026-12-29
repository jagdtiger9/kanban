<?php

declare(strict_types=1);

namespace App\User\Domain\Event;

use Aljerom\SymfonyBoilerplate\DomainEvents\DomainEventInterface;
use Aljerom\SymfonyBoilerplate\DomainEvents\DomainEventTrait;

/** Welcome letter goes out once the user proves the inbox. */
final class UserEmailConfirmed implements DomainEventInterface
{
    use DomainEventTrait;

    public function __construct(
        public string $userId,
        public string $email,
    ) {
        $this->initEvent($userId, $userId);
    }
}
