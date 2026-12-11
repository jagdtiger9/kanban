<?php

declare(strict_types=1);

namespace App\Board\Domain\Port;

use Ramsey\Uuid\UuidInterface;

interface ProjectTimezoneProvider
{
    public function timezoneForCard(UuidInterface $cardId): ?string;
}
