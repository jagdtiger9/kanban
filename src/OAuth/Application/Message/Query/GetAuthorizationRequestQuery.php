<?php

declare(strict_types=1);

namespace App\OAuth\Application\Message\Query;

use Aljerom\SymfonyBoilerplate\CQRS\Query;

/** The consent screen asks what it is consenting to; the OAuth query parameters as sent by the client. */
final class GetAuthorizationRequestQuery implements Query
{
    public function __construct(
        public string $clientId = '',
        public string $redirectUri = '',
        public string $responseType = '',
        public string $codeChallenge = '',
        public string $codeChallengeMethod = '',
        public string $resource = '',
        public string $actorId = '',
    ) {
    }
}
