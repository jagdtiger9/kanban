<?php

declare(strict_types=1);

namespace App\OAuth\Application\Service;

use App\OAuth\Domain\Entity\OAuthClient;

/** A checked authorization request (step 5): who asks, where the answer goes, for what. */
final readonly class AuthorizationRequest
{
    public function __construct(
        public OAuthClient $client,
        public string $redirectUri,
        public string $codeChallenge,
        public string $resource,
    ) {
    }
}
