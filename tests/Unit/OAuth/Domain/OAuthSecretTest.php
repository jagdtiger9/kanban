<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Domain;

use App\OAuth\Domain\ValueObject\OAuthSecret;
use App\Tests\Unit\OAuth\Application\Pkce;
use PHPUnit\Framework\TestCase;

final class OAuthSecretTest extends TestCase
{
    public function testGeneratedSecretsArePrefixedAndUnique(): void
    {
        $a = OAuthSecret::generate(OAuthSecret::ACCESS_PREFIX);
        $b = OAuthSecret::generate(OAuthSecret::ACCESS_PREFIX);

        self::assertStringStartsWith('oat_', $a);
        self::assertNotSame($a, $b);
        self::assertMatchesRegularExpression('/^oat_[A-Za-z0-9_-]{43}$/', $a);
    }

    public function testHashIsSha256Hex(): void
    {
        self::assertSame(hash('sha256', 'x'), OAuthSecret::hash('x'));
    }

    public function testPkceS256MatchesTheRfcExample(): void
    {
        self::assertTrue(Pkce::matches());
        self::assertFalse(OAuthSecret::pkceMatches('another-verifier', Pkce::CHALLENGE));
    }

    public function testMalformedVerifierNeverMatches(): void
    {
        // a short verifier whose challenge was computed honestly is still refused (RFC 7636 §4.1)
        $short = 'abc';
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $short, true)), '+/', '-_'), '=');
        self::assertFalse(OAuthSecret::pkceMatches($short, $challenge));

        $withSpace = str_repeat('a', 42) . ' ';
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $withSpace, true)), '+/', '-_'), '=');
        self::assertFalse(OAuthSecret::pkceMatches($withSpace, $challenge));

        $tooLong = str_repeat('a', 129);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $tooLong, true)), '+/', '-_'), '=');
        self::assertFalse(OAuthSecret::pkceMatches($tooLong, $challenge));

        // PCRE's $ would let a trailing newline through
        $withNewline = Pkce::VERIFIER . "\n";
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $withNewline, true)), '+/', '-_'), '=');
        self::assertFalse(OAuthSecret::pkceMatches($withNewline, $challenge));
    }

    public function testS256ChallengeMustBeACanonicalSha256(): void
    {
        self::assertTrue(OAuthSecret::isS256Challenge(Pkce::CHALLENGE));
        self::assertFalse(OAuthSecret::isS256Challenge(Pkce::CHALLENGE . "\n"), 'trailing newline');
        self::assertFalse(OAuthSecret::isS256Challenge(substr(Pkce::CHALLENGE, 0, 42)), 'too short');
        self::assertFalse(OAuthSecret::isS256Challenge(Pkce::CHALLENGE . 'A'), 'too long');
        // the last character carries 4 bits: "B" leaves a non-zero padding bit no SHA-256 produces
        self::assertFalse(OAuthSecret::isS256Challenge(substr(Pkce::CHALLENGE, 0, 42) . 'B'), 'non-canonical');
    }

    public function testRefreshTokensCarryTheirFamily(): void
    {
        $family = OAuthSecret::generateRefreshFamily();
        $first = OAuthSecret::generateRefresh($family);
        $second = OAuthSecret::generateRefresh($family);

        self::assertMatchesRegularExpression('/^ort_[0-9a-f]{32}_[A-Za-z0-9_-]{43}$/D', $first);
        self::assertNotSame($first, $second);
        self::assertSame($family, OAuthSecret::refreshFamily($first));
        self::assertSame($family, OAuthSecret::refreshFamily($second));
        self::assertNotSame($family, OAuthSecret::generateRefreshFamily());
    }

    public function testAnythingButAWellFormedRefreshTokenHasNoFamily(): void
    {
        $token = OAuthSecret::generateRefresh(OAuthSecret::generateRefreshFamily());

        self::assertNull(OAuthSecret::refreshFamily(OAuthSecret::generate(OAuthSecret::REFRESH_PREFIX)), 'older format');
        self::assertNull(OAuthSecret::refreshFamily($token . "\n"));
        self::assertNull(OAuthSecret::refreshFamily('oat_' . substr($token, 4)));
        self::assertNull(OAuthSecret::refreshFamily(strtoupper($token)));
    }
}
