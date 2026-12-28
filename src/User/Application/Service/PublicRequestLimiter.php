<?php

declare(strict_types=1);

namespace App\User\Application\Service;

use App\User\Domain\Exception\TooManyRequestsException;

/** Counts anonymous requests per client IP; the limit comes from registration settings. */
interface PublicRequestLimiter
{
    /**
     * @throws TooManyRequestsException
     */
    public function consume(string $action, int $perHour): void;
}
