<?php

declare(strict_types=1);

namespace App\OAuth\Domain\ValueObject;

/**
 * Random opaque secrets (codes and tokens). Only their SHA-256 hash is stored, so a leaked
 * database does not give working tokens. The prefix tells the kind apart in logs and
 * secret scanners, and keeps them apart from the manual knb_ tokens.
 *
 * A refresh token carries its connection's family — `ort_<family>_<random>`, the family being
 * 32 random hex digits shared by every refresh token of one connection. It lets the server
 * recognize a refresh token of any older generation as a replay (RFC 9700 §4.14.2) without
 * keeping the history; the family is secret like the token itself, so nobody else can name it.
 */
final class OAuthSecret
{
    public const string CODE_PREFIX = 'oac_';
    public const string ACCESS_PREFIX = 'oat_';
    public const string REFRESH_PREFIX = 'ort_';

    private const int BYTES = 32;
    private const int FAMILY_BYTES = 16;
    private const string REFRESH_PATTERN = '/^ort_([0-9a-f]{32})_[A-Za-z0-9_-]{43}$/D';
    // RFC 7636 §4.1: 43–128 unreserved characters
    private const string VERIFIER_PATTERN = '/^[A-Za-z0-9._~-]{43,128}$/D';
    // BASE64URL of 32 bytes without padding: 43 characters, the last one carries 4 bits
    private const string S256_CHALLENGE_PATTERN = '/^[A-Za-z0-9_-]{42}[AEIMQUYcgkosw048]$/D';

    public static function generate(string $prefix): string
    {
        return $prefix . self::random();
    }

    public static function generateRefreshFamily(): string
    {
        return bin2hex(random_bytes(self::FAMILY_BYTES));
    }

    public static function generateRefresh(string $family): string
    {
        if (preg_match('/^[0-9a-f]{32}$/D', $family) !== 1) {
            throw new \InvalidArgumentException('A refresh family is 32 hex digits');
        }

        return self::REFRESH_PREFIX . $family . '_' . self::random();
    }

    /** @return string|null the family of a well-formed refresh token, null for anything else */
    public static function refreshFamily(string $refreshToken): ?string
    {
        return preg_match(self::REFRESH_PATTERN, $refreshToken, $match) === 1 ? $match[1] : null;
    }

    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    public static function isS256Challenge(string $challenge): bool
    {
        return preg_match(self::S256_CHALLENGE_PATTERN, $challenge) === 1;
    }

    /**
     * PKCE S256 (RFC 7636 §4.6): BASE64URL(SHA256(verifier)) must equal the challenge. A verifier
     * that breaks the §4.1 syntax never matches.
     */
    public static function pkceMatches(string $verifier, string $challenge): bool
    {
        if (preg_match(self::VERIFIER_PATTERN, $verifier) !== 1) {
            return false;
        }
        $computed = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return hash_equals($challenge, $computed);
    }

    private static function random(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(self::BYTES)), '+/', '-_'), '=');
    }
}
