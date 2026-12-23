<?php

declare(strict_types=1);

namespace App\UserEvent\Domain\Service\Rule;

use Aljerom\SymfonyBoilerplate\DomainEvents\DomainEventInterface;
use App\Project\Domain\Event\ProjectMemberAdded;
use App\UserEvent\Domain\Enum\UserEventType;
use App\UserEvent\Domain\Service\RecipientRule;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class ProjectMemberAddedRule implements RecipientRule
{
    public function supports(DomainEventInterface $event): bool
    {
        return $event instanceof ProjectMemberAdded;
    }

    public function type(): UserEventType
    {
        return UserEventType::ProjectMemberAdded;
    }

    public function recipients(DomainEventInterface $event): array
    {
        if (!$event instanceof ProjectMemberAdded) {
            return [];
        }

        return [Uuid::fromString($event->userId)];
    }
}
