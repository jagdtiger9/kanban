<?php

declare(strict_types=1);

namespace App\User\Domain\Event;

use Aljerom\SymfonyBoilerplate\DomainEvents\DomainEventInterface;
use Aljerom\SymfonyBoilerplate\DomainEvents\DomainEventTrait;

final class UserDisplayNameChanged implements DomainEventInterface
{
    use DomainEventTrait;

    public function __construct(
        public string $userId,
        public string $oldName,
        public string $newName,
    ) {
        $this->initEvent($userId, $userId);
    }
}
