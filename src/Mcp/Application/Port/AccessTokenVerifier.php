<?php

declare(strict_types=1);

namespace App\Mcp\Application\Port;

use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Checks a Bearer token that is not a manual knb_ token — an OAuth access token issued
 * for the MCP resource (step 8 of the OAuth flow, mk/docs/tz/tz_oauth01.md). The OAuth
 * module implements it; every implementation is picked up by its tag, so Mcp needs no
 * change when one is added. With none, only knb_ tokens work.
 */
#[AutoconfigureTag(self::TAG)]
interface AccessTokenVerifier
{
    public const string TAG = 'mcp.access_token_verifier';

    /**
     * @param string $resource the absolute MCP address the token must be issued for,
     *                         e.g. https://example.com/api/mcp
     *
     * @return UuidInterface|null the user the token acts for, or null when it is not valid for this resource
     */
    public function verify(string $token, string $resource): ?UuidInterface;
}
