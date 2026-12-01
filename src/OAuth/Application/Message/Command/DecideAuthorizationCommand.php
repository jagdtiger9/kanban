<?php

declare(strict_types=1);

namespace App\OAuth\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;

/** "Allow" or "Deny" on the consent screen, with the same OAuth parameters it was shown for. */
final class DecideAuthorizationCommand implements Command
{
    public function __construct(
        public string $clientId = '',
        public string $redirectUri = '',
        public string $responseType = '',
        public string $codeChallenge = '',
        public string $codeChallengeMethod = '',
        public string $resource = '',
        public string $state = '',
        public bool $approve = false,
        public string $actorId = '',
    ) {
    }
}
