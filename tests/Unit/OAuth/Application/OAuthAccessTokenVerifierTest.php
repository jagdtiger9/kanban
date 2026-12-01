<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Application;

use App\OAuth\Application\Service\IssuedTokens;
use App\OAuth\Application\Service\OAuthAccessTokenVerifier;
use PHPUnit\Framework\TestCase;

final class OAuthAccessTokenVerifierTest extends TestCase
{
    public function testAnIssuedAccessTokenNamesItsUserForItsResource(): void
    {
        $scenario = new OAuthScenario();
        $tokens = $scenario->exchange($scenario->allow());
        self::assertInstanceOf(IssuedTokens::class, $tokens);
        $verifier = new OAuthAccessTokenVerifier($scenario->tokens, $scenario->clock);

        self::assertTrue($scenario->userId->equals($verifier->verify($tokens->accessToken, FixedProtectedResources::RESOURCE)));
        self::assertNotNull(array_values($scenario->tokens->tokens)[0]->lastUsedAt());
        self::assertNull($verifier->verify($tokens->accessToken, 'https://other.example/api/mcp'));
        self::assertNull($verifier->verify('oat_unknown', FixedProtectedResources::RESOURCE));
        self::assertNull($verifier->verify($tokens->refreshToken, FixedProtectedResources::RESOURCE));
    }

    public function testAnExpiredAccessTokenIsRefused(): void
    {
        $scenario = new OAuthScenario();
        $tokens = $scenario->exchange($scenario->allow());
        self::assertInstanceOf(IssuedTokens::class, $tokens);
        $scenario->clock->modify('+61 minutes');

        self::assertNull((new OAuthAccessTokenVerifier($scenario->tokens, $scenario->clock))->verify($tokens->accessToken, FixedProtectedResources::RESOURCE));
    }
}
