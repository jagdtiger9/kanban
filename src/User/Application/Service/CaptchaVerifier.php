<?php

declare(strict_types=1);

namespace App\User\Application\Service;

use App\User\Domain\Exception\CaptchaFailedException;

interface CaptchaVerifier
{
    /**
     * @param string $action the action the form declared when it asked for the token
     *
     * @throws CaptchaFailedException
     */
    public function verify(string $token, string $action): void;
}
