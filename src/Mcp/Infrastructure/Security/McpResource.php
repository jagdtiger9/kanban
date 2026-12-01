<?php

declare(strict_types=1);

namespace App\Mcp\Infrastructure\Security;

use Symfony\Component\HttpFoundation\Request;

/**
 * Addresses the OAuth discovery needs (RFC 9728), built from the request host: no database,
 * and the same code answers on localhost, behind ngrok and in production.
 */
final class McpResource
{
    public const string PATH = '/api/mcp';
    // under /api, so web servers that pass only /api to PHP need no extra rule; clients take
    // this address from the WWW-Authenticate header of a 401 (MCP spec)
    public const string METADATA_PATH = self::PATH . '/oauth-protected-resource';

    /** The resource an access token must be issued for — the MCP address itself. */
    public static function resource(Request $request): string
    {
        return $request->getSchemeAndHttpHost() . self::PATH;
    }

    public static function metadataUrl(Request $request): string
    {
        return $request->getSchemeAndHttpHost() . self::METADATA_PATH;
    }

    /** The authorization server is this site: its own metadata sits at /.well-known/oauth-authorization-server. */
    public static function authorizationServer(Request $request): string
    {
        return $request->getSchemeAndHttpHost();
    }
}
