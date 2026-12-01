<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Application;

use App\OAuth\Application\Port\AccountEmails;
use Ramsey\Uuid\UuidInterface;

final class FixedAccountEmails implements AccountEmails
{
    /**
     * @param array<string, string> $emails user id => e-mail
     */
    public function __construct(private array $emails)
    {
    }

    public function emailOf(UuidInterface $userId): ?string
    {
        return $this->emails[$userId->toString()] ?? null;
    }
}
