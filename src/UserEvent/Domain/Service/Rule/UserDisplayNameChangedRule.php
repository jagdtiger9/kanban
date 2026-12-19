<?php

declare(strict_types=1);

namespace App\UserEvent\Domain\Service\Rule;

use Aljerom\SymfonyBoilerplate\DomainEvents\DomainEventInterface;
use App\User\Domain\Event\UserDisplayNameChanged;
use App\UserEvent\Domain\Enum\UserEventType;
use App\UserEvent\Domain\Port\CoMembersProvider;
use App\UserEvent\Domain\Service\RecipientRule;
use Ramsey\Uuid\Uuid;

final class UserDisplayNameChangedRule implements RecipientRule
{
    public function __construct(private CoMembersProvider $coMembers)
    {
    }

    public function supports(DomainEventInterface $event): bool
    {
        return $event instanceof UserDisplayNameChanged;
    }

    public function type(): UserEventType
    {
        return UserEventType::UserDisplayNameChanged;
    }

    public function recipients(DomainEventInterface $event): array
    {
        if (!$event instanceof UserDisplayNameChanged) {
            return [];
        }

        return $this->coMembers->coMemberIds(Uuid::fromString($event->userId));
    }
}
