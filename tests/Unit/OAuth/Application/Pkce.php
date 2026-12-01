<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Application;

use App\OAuth\Domain\ValueObject\OAuthSecret;

final class Pkce
{
    public const string VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
    // RFC 7636 appendix B
    public const string CHALLENGE = 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM';

    public static function matches(): bool
    {
        return OAuthSecret::pkceMatches(self::VERIFIER, self::CHALLENGE);
    }
}
