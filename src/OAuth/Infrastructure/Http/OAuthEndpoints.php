<?php

declare(strict_types=1);

namespace App\OAuth\Infrastructure\Http;

use Symfony\Component\HttpFoundation\Request;

/**
 * Where the OAuth endpoints live. Built from the request host, like the MCP addresses, so
 * the same code answers on localhost, behind ngrok and in production. Everything except
 * the metadata and the consent page sits under /api, which the web server already passes
 * to PHP; the consent page is an SPA route.
 */
final class OAuthEndpoints
{
    public const string METADATA_PATH = '/.well-known/oauth-authorization-server';
    // clients also try the OpenID Connect discovery address; the same document is served there
    public const string OPENID_PATH = '/.well-known/openid-configuration';
    public const string AUTHORIZE_PATH = '/oauth/authorize';
    public const string TOKEN_PATH = '/api/oauth/token';
    public const string REGISTER_PATH = '/api/oauth/register';

    /** The issuer is the site itself, as the MCP resource metadata names it. */
    public static function issuer(Request $request): string
    {
        return $request->getSchemeAndHttpHost();
    }

    /**
     * The authorization server metadata (RFC 8414). A client that takes the MCP address for
     * the issuer looks under `/.well-known/…/api/mcp`; the issuer then names that path,
     * because clients check it against the address they asked. The endpoints stay the same.
     *
     * @return array<string, mixed>
     */
    public static function metadata(Request $request, string $issuerPath = ''): array
    {
        $host = self::issuer($request);

        return [
            'issuer' => $host . $issuerPath,
            'authorization_endpoint' => $host . self::AUTHORIZE_PATH,
            'token_endpoint' => $host . self::TOKEN_PATH,
            'registration_endpoint' => $host . self::REGISTER_PATH,
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
        ];
    }
}
