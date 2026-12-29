<?php

declare(strict_types=1);

namespace App\User\Application\Service;

/** Absolute links to SPA pages, for letters. */
interface FrontendLinks
{
    public function confirmEmail(string $token): string;

    public function resetPassword(string $token): string;

    public function login(): string;
}
