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
}
