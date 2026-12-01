<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Application;

use App\OAuth\Application\Message\Command\DecideAuthorizationCommand;
use App\OAuth\Application\Message\Command\IssueTokenCommand;
use App\OAuth\Application\MessageHandler\DecideAuthorizationCommandHandler;
use App\OAuth\Application\MessageHandler\IssueTokenCommandHandler;
use App\OAuth\Application\Service\AuthorizationRequestValidator;
use App\OAuth\Application\Service\IssuedTokens;
use App\OAuth\Application\Service\TokenResult;
use App\OAuth\Domain\Entity\OAuthClient;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\Clock\MockClock;

/** The whole flow on in-memory repositories: register → allow → exchange → refresh. */
final class OAuthScenario
{
    public const string REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    public InMemoryOAuthClientRepository $clients;
    public InMemoryAuthorizationCodeRepository $codes;
    public InMemoryOAuthTokenRepository $tokens;
    public MockClock $clock;
    public OAuthClient $client;
    public UuidInterface $userId;

    public function __construct()
    {
        $this->clients = new InMemoryOAuthClientRepository();
        $this->codes = new InMemoryAuthorizationCodeRepository();
        $this->tokens = new InMemoryOAuthTokenRepository();
        $this->clock = new MockClock('2026-11-28 12:00:00');
        $this->userId = Uuid::uuid4();
        $this->client = OAuthClient::register(Uuid::uuid4(), 'Claude', [self::REDIRECT], $this->clock->now());
        $this->clients->save($this->client);
    }

    public function validator(): AuthorizationRequestValidator
    {
        return new AuthorizationRequestValidator($this->clients, new FixedProtectedResources());
    }

    public function decide(string $decision = DecideAuthorizationCommand::ALLOW, string $state = 'st-1', ?string $accountId = null): string
    {
        $handler = new DecideAuthorizationCommandHandler($this->validator(), $this->codes, $this->clock);

        return $handler(new DecideAuthorizationCommand(
            clientId: $this->client->id()->toString(),
            redirectUri: self::REDIRECT,
            responseType: 'code',
            codeChallenge: Pkce::CHALLENGE,
            codeChallengeMethod: 'S256',
            resource: FixedProtectedResources::RESOURCE,
            state: $state,
            decision: $decision,
            accountId: $accountId ?? $this->userId->toString(),
            actorId: $this->userId->toString(),
        ));
    }

    /** @return string the code from the redirect */
    public function allow(): string
    {
        parse_str((string)parse_url($this->decide(), PHP_URL_QUERY), $query);

        return (string)$query['code'];
    }

    public function token(IssueTokenCommand $command): TokenResult
    {
        $handler = new IssueTokenCommandHandler($this->clients, $this->codes, $this->tokens, new FixedProtectedResources(), $this->clock);

        return $handler($command);
    }

    public function exchange(string $code, string $verifier = Pkce::VERIFIER): IssuedTokens
    {
        return $this->exchangeResult($code, $verifier)->tokensOrThrow();
    }

    public function exchangeResult(string $code, string $verifier = Pkce::VERIFIER): TokenResult
    {
        return $this->token(new IssueTokenCommand(
            grantType: 'authorization_code',
            clientId: $this->client->id()->toString(),
            code: $code,
            redirectUri: self::REDIRECT,
            codeVerifier: $verifier,
            resource: FixedProtectedResources::RESOURCE,
        ));
    }

    public function refresh(string $refreshToken): IssuedTokens
    {
        return $this->refreshResult($refreshToken)->tokensOrThrow();
    }

    public function refreshResult(string $refreshToken): TokenResult
    {
        return $this->token(new IssueTokenCommand(
            grantType: 'refresh_token',
            clientId: $this->client->id()->toString(),
            refreshToken: $refreshToken,
        ));
    }
}
