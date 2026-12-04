<?php

declare(strict_types=1);

namespace App\OAuth\Application\Service;

use App\OAuth\Application\Port\ProtectedResources;
use App\OAuth\Domain\Exception\OAuthException;
use App\OAuth\Domain\Repository\OAuthClientRepository;
use App\OAuth\Domain\ValueObject\OAuthSecret;
use Ramsey\Uuid\Uuid;

/**
 * Checks an authorization request the same way for the consent screen and for the
 * decision, so "Allow" cannot be sent with parameters the screen never showed.
 */
final class AuthorizationRequestValidator
{
    public function __construct(
        private OAuthClientRepository $clientRepository,
        private ProtectedResources $resources,
    ) {
    }

    public function validate(
        string $clientId,
        string $redirectUri,
        string $responseType,
        string $codeChallenge,
        string $codeChallengeMethod,
        string $resource,
    ): AuthorizationRequest {
        $client = Uuid::isValid($clientId) ? $this->clientRepository->findById(Uuid::fromString($clientId)) : null;
        // invalid_client is a token-endpoint error (401); here the user is shown the problem
        if ($client === null) {
            throw OAuthException::invalidRequest('Unknown client_id: the application is not registered');
        }
        if (!$client->allowsRedirectUri($redirectUri)) {
            throw OAuthException::invalidRequest('redirect_uri is not registered for this client');
        }
        if ($responseType !== 'code') {
            throw new OAuthException(OAuthException::UNSUPPORTED_RESPONSE_TYPE, 'Only response_type=code is supported');
        }
        // OAuth 2.1: PKCE is required, and only S256 (plain gives no protection)
        if ($codeChallengeMethod !== 'S256') {
            throw OAuthException::invalidRequest('code_challenge_method must be S256');
        }
        // an S256 challenge that no verifier can produce would fail only at the token step
        if (!OAuthSecret::isS256Challenge($codeChallenge)) {
            throw OAuthException::invalidRequest('code_challenge is missing or malformed');
        }

        return new AuthorizationRequest(
            $client,
            $redirectUri,
            $codeChallenge,
            $this->resources->resolve($resource === '' ? null : $resource),
        );
    }
}
