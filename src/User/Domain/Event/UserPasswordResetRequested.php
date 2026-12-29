<?php

declare(strict_types=1);

namespace App\User\Domain\Event;

use Aljerom\SymfonyBoilerplate\DomainEvents\DomainEventInterface;
use Aljerom\SymfonyBoilerplate\DomainEvents\DomainEventTrait;

final class UserPasswordResetRequested implements DomainEventInterface
{
    use DomainEventTrait;

    public function __construct(
        public string $userId,
    ) {
        $this->initEvent($userId, $userId);
    }
}
