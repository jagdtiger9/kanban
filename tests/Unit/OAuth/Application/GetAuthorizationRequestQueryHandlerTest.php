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

        $info = (new GetAuthorizationRequestQueryHandler($scenario->validator()))($this->query($scenario, []));

        self::assertSame(['clientName' => 'Claude', 'redirectHost' => 'claude.ai'], $info);
    }

    /**
     * @param array<string, string> $override
     */
    #[DataProvider('badRequests')]
    public function testRefusesABadRequest(array $override, string $error): void
    {
        $scenario = new OAuthScenario();

        try {
            (new GetAuthorizationRequestQueryHandler($scenario->validator()))($this->query($scenario, $override));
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
        yield 'another resource' => [['resource' => 'https://other.example/api/mcp'], OAuthException::INVALID_TARGET];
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
