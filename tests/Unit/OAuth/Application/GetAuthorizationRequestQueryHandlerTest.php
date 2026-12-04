<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Application;

use App\OAuth\Application\Message\Query\GetAuthorizationRequestQuery;
use App\OAuth\Application\MessageHandler\GetAuthorizationRequestQueryHandler;
use App\OAuth\Domain\Exception\OAuthException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class GetAuthorizationRequestQueryHandlerTest extends TestCase
{
    public function testDescribesAValidRequest(): void
    {
        $scenario = new OAuthScenario();

        $info = $this->handler($scenario)($this->query($scenario, []));

        self::assertSame([
            'clientName' => 'Claude',
            'redirectHost' => 'claude.ai',
            'accountId' => $scenario->userId->toString(),
            'accountEmail' => 'me@example.com',
        ], $info);
    }

    /**
     * @param array<string, string> $override
     */
    #[DataProvider('badRequests')]
    public function testRefusesABadRequest(array $override, string $error): void
    {
        $scenario = new OAuthScenario();

        try {
            $this->handler($scenario)($this->query($scenario, $override));
            self::fail('Expected a refusal');
        } catch (OAuthException $e) {
            self::assertSame($error, $e->error);
        }
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function badRequests(): iterable
    {
        yield 'unknown client' => [['clientId' => Uuid::uuid4()->toString()], OAuthException::INVALID_REQUEST];
        yield 'malformed client' => [['clientId' => 'nope'], OAuthException::INVALID_REQUEST];
        yield 'unregistered redirect' => [['redirectUri' => 'https://evil.example/cb'], OAuthException::INVALID_REQUEST];
        yield 'implicit flow' => [['responseType' => 'token'], OAuthException::UNSUPPORTED_RESPONSE_TYPE];
        yield 'plain PKCE' => [['codeChallengeMethod' => 'plain'], OAuthException::INVALID_REQUEST];
        yield 'no PKCE' => [['codeChallenge' => ''], OAuthException::INVALID_REQUEST];
        yield 'challenge longer than a SHA-256' => [['codeChallenge' => str_repeat('a', 44)], OAuthException::INVALID_REQUEST];
        yield 'challenge shorter than a SHA-256' => [['codeChallenge' => str_repeat('a', 42)], OAuthException::INVALID_REQUEST];
        yield 'challenge with a trailing newline' => [['codeChallenge' => Pkce::CHALLENGE . "\n"], OAuthException::INVALID_REQUEST];
        yield 'another resource' => [['resource' => 'https://other.example/api/mcp'], OAuthException::INVALID_TARGET];
    }

    private function handler(OAuthScenario $scenario): GetAuthorizationRequestQueryHandler
    {
        return new GetAuthorizationRequestQueryHandler(
            $scenario->validator(),
            new FixedAccountEmails([$scenario->userId->toString() => 'me@example.com']),
        );
    }

    /**
     * @param array<string, string> $override
     */
    private function query(OAuthScenario $scenario, array $override): GetAuthorizationRequestQuery
    {
        return new GetAuthorizationRequestQuery(...[
            'clientId' => $scenario->client->id()->toString(),
            'redirectUri' => OAuthScenario::REDIRECT,
            'responseType' => 'code',
            'codeChallenge' => Pkce::CHALLENGE,
            'codeChallengeMethod' => 'S256',
            'resource' => FixedProtectedResources::RESOURCE,
            'actorId' => $scenario->userId->toString(),
            ...$override,
        ]);
    }
}
