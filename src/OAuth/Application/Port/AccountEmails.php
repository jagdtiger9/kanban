<?php

declare(strict_types=1);

namespace App\OAuth\Application\Port;

use Ramsey\Uuid\UuidInterface;

/** The e-mail of a user account, to show the user which account an application asks for. */
interface AccountEmails
{
    public function emailOf(UuidInterface $userId): ?string;
}
