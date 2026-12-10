<?php

declare(strict_types=1);

namespace App\OAuth\Application\Service;

use App\OAuth\Domain\Repository\OAuthTokenRepository;
use App\OAuth\Domain\ValueObject\OAuthSecret;
use App\Shared\Application\Security\AccessTokenVerifier;
use Psr\Clock\ClockInterface;
use Ramsey\Uuid\UuidInterface;

/**
 * Step 8: the MCP authenticator asks this for every Bearer token that is not a manual
 * knb_ token. Picked up by the port's tag; nothing in src/Mcp names this class.
 */
final class OAuthAccessTokenVerifier implements AccessTokenVerifier
{
    public function __construct(
        private OAuthTokenRepository $tokenRepository,
        private ClockInterface $clock,
    ) {
    }

    public function verify(string $token, string $resource): ?UuidInterface
    {
        if (!str_starts_with($token, OAuthSecret::ACCESS_PREFIX)) {
            return null;
        }
        $stored = $this->tokenRepository->findByAccessHash(OAuthSecret::hash($token));
        $now = $this->clock->now();
        if ($stored === null || !$stored->allowsAccess($resource, $now)) {
            return null;
        }
        if ($stored->touch($now)) {
            $this->tokenRepository->touchLastUsed($stored->id(), $now);
        }

        return $stored->userId();
    }
}
