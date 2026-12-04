<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Application;

use App\OAuth\Application\Message\Command\IssueTokenCommand;
use App\OAuth\Application\Service\IssuedTokens;
use App\OAuth\Domain\Exception\OAuthException;
use App\OAuth\Domain\ValueObject\OAuthSecret;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class IssueTokenCommandHandlerTest extends TestCase
{
    public function testExchangesTheCodeForAPairOfTokens(): void
    {
        $scenario = new OAuthScenario();

        $tokens = $scenario->exchange($scenario->allow());

        self::assertInstanceOf(IssuedTokens::class, $tokens);
        self::assertStringStartsWith('oat_', $tokens->accessToken);
        self::assertStringStartsWith('ort_', $tokens->refreshToken);
        self::assertSame(3600, $tokens->expiresIn);
        self::assertCount(1, $scenario->tokens->tokens);
    }

    public function testAWrongVerifierIsRefused(): void
    {
        $scenario = new OAuthScenario();

        $this->expectException(OAuthException::class);

        $scenario->exchange($scenario->allow(), 'wrong-verifier-wrong-verifier-wrong-verifier');
    }

    public function testAReplayedCodeRevokesTheTokensOfTheFirstExchange(): void
    {
        $scenario = new OAuthScenario();
        $code = $scenario->allow();
        $scenario->exchange($code);

        $replay = $scenario->exchangeResult($code);

        self::assertTrue($replay->isRejected());
        self::assertSame(OAuthException::INVALID_GRANT, $replay->error()?->error);
        $token = array_values($scenario->tokens->tokens)[0];
        self::assertNotNull($token->revokedAt());
    }

    public function testRefreshRotatesThePair(): void
    {
        $scenario = new OAuthScenario();
        $first = $scenario->exchange($scenario->allow());
        self::assertInstanceOf(IssuedTokens::class, $first);
        $scenario->clock->modify('+2 hours');

        $second = $scenario->refresh($first->refreshToken);

        self::assertInstanceOf(IssuedTokens::class, $second);
        self::assertNotSame($first->refreshToken, $second->refreshToken);
        self::assertCount(1, $scenario->tokens->tokens, 'the same connection row');
    }

    public function testARefreshTokenSeveralGenerationsOldRevokesTheConnection(): void
    {
        $scenario = new OAuthScenario();
        $first = $scenario->exchange($scenario->allow());
        $second = $scenario->refresh($first->refreshToken);
        $third = $scenario->refresh($second->refreshToken);

        $replay = $scenario->refreshResult($first->refreshToken);

        self::assertTrue($replay->isRejected());
        $token = array_values($scenario->tokens->tokens)[0];
        self::assertNotNull($token->revokedAt());
        $this->expectException(OAuthException::class);
        $scenario->refresh($third->refreshToken);
    }

    public function testAnUnknownRefreshFamilyIsRefusedWithoutTouchingConnections(): void
    {
        $scenario = new OAuthScenario();
        $scenario->exchange($scenario->allow());

        try {
            $scenario->refresh(OAuthSecret::generateRefresh(OAuthSecret::generateRefreshFamily()));
            self::fail('Expected invalid_grant');
        } catch (OAuthException $e) {
            self::assertSame(OAuthException::INVALID_GRANT, $e->error);
        }
        self::assertNull(array_values($scenario->tokens->tokens)[0]->revokedAt());
    }

    public function testATokenIssuedBeforeFamiliesGetsOneOnRefresh(): void
    {
        $scenario = new OAuthScenario();
        $scenario->exchange($scenario->allow());
        $token = array_values($scenario->tokens->tokens)[0];
        // a row stored before families existed: an old-format refresh token and no family
        $legacy = OAuthSecret::generate(OAuthSecret::REFRESH_PREFIX);
        (function () use ($legacy): void {
            $this->refreshTokenHash = OAuthSecret::hash($legacy);
            $this->refreshFamilyHash = null;
        })->call($token);

        $renewed = $scenario->refresh($legacy);

        $family = OAuthSecret::refreshFamily($renewed->refreshToken);
        self::assertNotNull($family);
        self::assertSame($family, OAuthSecret::refreshFamily($scenario->refresh($renewed->refreshToken)->refreshToken), 'the family stays');
    }

    public function testAReplayedRefreshTokenRevokesTheConnection(): void
    {
        $scenario = new OAuthScenario();
        $first = $scenario->exchange($scenario->allow());
        $second = $scenario->refresh($first->refreshToken);

        $replay = $scenario->refreshResult($first->refreshToken);

        self::assertTrue($replay->isRejected());
        self::assertSame(OAuthException::INVALID_GRANT, $replay->error()?->error);
        $token = array_values($scenario->tokens->tokens)[0];
        self::assertNotNull($token->revokedAt(), 'the replay is committed as a revocation');

        $this->expectException(OAuthException::class);
        $scenario->refresh($second->refreshToken);
    }

    public function testUnknownClientAndGrantTypeAreRefused(): void
    {
        $scenario = new OAuthScenario();

        try {
            $scenario->token(new IssueTokenCommand(grantType: 'authorization_code', clientId: Uuid::uuid4()->toString()));
            self::fail('Expected invalid_client');
        } catch (OAuthException $e) {
            self::assertSame(OAuthException::INVALID_CLIENT, $e->error);
        }

        try {
            $scenario->token(new IssueTokenCommand(grantType: 'password', clientId: $scenario->client->id()->toString()));
            self::fail('Expected unsupported_grant_type');
        } catch (OAuthException $e) {
            self::assertSame(OAuthException::UNSUPPORTED_GRANT_TYPE, $e->error);
        }
    }
}
