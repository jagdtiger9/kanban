<?php

declare(strict_types=1);

namespace App\Shared\Application\Security;

use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Checks a Bearer token the resource server cannot verify itself — an OAuth access token
 * issued for a protected resource (step 8 of the OAuth flow, mk/docs/tz/tz_oauth01.md).
 * The OAuth module implements it; implementations are picked up by their tag, so the
 * resource server needs no change when another issuer is added.
 */
#[AutoconfigureTag(self::TAG)]
interface AccessTokenVerifier
{
    public const string TAG = 'security.access_token_verifier';

    /**
     * @param string $resource the absolute resource address the token must be issued for,
     *                         e.g. https://example.com/api/mcp
     *
     * @return UuidInterface|null the user the token acts for, or null when it is not valid for this resource
     */
    public function verify(string $token, string $resource): ?UuidInterface;
}
