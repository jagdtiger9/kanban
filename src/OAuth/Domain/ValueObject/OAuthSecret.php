<?php

declare(strict_types=1);

namespace App\OAuth\Domain\ValueObject;

/**
 * Random opaque secrets (codes and tokens). Only their SHA-256 hash is stored, so a leaked
 * database does not give working tokens. The prefix tells the kind apart in logs and
 * secret scanners, and keeps them apart from the manual knb_ tokens.
 */
final class OAuthSecret
{
    public const string CODE_PREFIX = 'oac_';
    public const string ACCESS_PREFIX = 'oat_';
    public const string REFRESH_PREFIX = 'ort_';

    private const int BYTES = 32;

    public static function generate(string $prefix): string
    {
        return $prefix . rtrim(strtr(base64_encode(random_bytes(self::BYTES)), '+/', '-_'), '=');
    }

    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    /** PKCE S256 (RFC 7636 §4.6): BASE64URL(SHA256(verifier)) must equal the challenge. */
    public static function pkceMatches(string $verifier, string $challenge): bool
    {
        $computed = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return hash_equals($challenge, $computed);
    }
}
