<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Application;

use App\OAuth\Application\Service\IssuedTokens;
use App\OAuth\Application\Service\TokenResult;
use App\OAuth\Domain\Exception\OAuthException;
use PHPUnit\Framework\TestCase;

final class TokenResultTest extends TestCase
{
    public function testIssuedResultHandsOutTheTokens(): void
    {
        $tokens = new IssuedTokens('oat_a', 'ort_r', 3600);

        $result = TokenResult::issued($tokens);

        self::assertFalse($result->isRejected());
        self::assertNull($result->error());
        self::assertSame($tokens, $result->tokensOrThrow());
    }

    public function testRejectedResultThrowsItsError(): void
    {
        $error = OAuthException::invalidGrant('The authorization code was already used');

        $result = TokenResult::rejected($error);

        self::assertTrue($result->isRejected());
        self::assertSame($error, $result->error());
        $this->expectExceptionObject($error);
        $result->tokensOrThrow();
    }
}
