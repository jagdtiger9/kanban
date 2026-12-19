<?php

declare(strict_types=1);

namespace App\UserEvent\Domain\Port;

use Ramsey\Uuid\UuidInterface;

interface CoMembersProvider
{
    /**
     * Users who share at least one project with the given user (the user included).
     *
     * @return list<UuidInterface>
     */
    public function coMemberIds(UuidInterface $userId): array;
}
