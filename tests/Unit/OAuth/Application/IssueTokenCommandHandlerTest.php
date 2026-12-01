<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Application;

use App\OAuth\Application\Message\Command\IssueTokenCommand;
use App\OAuth\Application\Service\IssuedTokens;
use App\OAuth\Domain\Exception\OAuthException;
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

        $replay = $scenario->exchange($code);

        self::assertInstanceOf(OAuthException::class, $replay);
        self::assertSame(OAuthException::INVALID_GRANT, $replay->error);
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

        $this->expectException(OAuthException::class);
        $scenario->refresh($first->refreshToken);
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
