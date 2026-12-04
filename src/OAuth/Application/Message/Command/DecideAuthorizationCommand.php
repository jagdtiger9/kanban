<?php

declare(strict_types=1);

namespace App\OAuth\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;

/** "Allow" or "Deny" on the consent screen, with the same OAuth parameters it was shown for. */
final class DecideAuthorizationCommand implements Command
{
    public const string ALLOW = 'allow';
    public const string DENY = 'deny';

    public function __construct(
        public string $clientId = '',
        public string $redirectUri = '',
        public string $responseType = '',
        public string $codeChallenge = '',
        public string $codeChallengeMethod = '',
        public string $resource = '',
        public string $state = '',
        /** "allow" or "deny" — a string, so a sloppy "false" cannot be read as consent */
        public string $decision = '',
        /** the account the consent screen showed; must still be the signed-in one */
        public string $accountId = '',
        public string $actorId = '',
    ) {
    }
}
