<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Application;

use App\OAuth\Application\Message\Command\CleanupOAuthCommand;
use App\OAuth\Application\Message\Command\RevokeConnectionCommand;
use App\OAuth\Application\Message\Query\ListConnectionsQuery;
use App\OAuth\Application\MessageHandler\CleanupOAuthCommandHandler;
use App\OAuth\Application\MessageHandler\ListConnectionsQueryHandler;
use App\OAuth\Application\MessageHandler\RevokeConnectionCommandHandler;
use App\OAuth\Application\Service\IssuedTokens;
use App\OAuth\Application\Service\OAuthAccessTokenVerifier;
use App\OAuth\Domain\Exception\ConnectionNotFoundException;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class ConnectionsHandlersTest extends TestCase
{
    public function testListsTheUsersConnectionsWithTheApplicationName(): void
    {
        $scenario = new OAuthScenario();
        $scenario->exchange($scenario->allow());

        $list = (new ListConnectionsQueryHandler($scenario->tokens, $scenario->clients, $scenario->clock))(
            new ListConnectionsQuery($scenario->userId->toString()),
        );

        self::assertCount(1, $list);
        self::assertSame('Claude', $list[0]['clientName']);
        self::assertSame([], (new ListConnectionsQueryHandler($scenario->tokens, $scenario->clients, $scenario->clock))(
            new ListConnectionsQuery(Uuid::uuid4()->toString()),
        ));
    }

    public function testDisconnectStopsTheAccessToken(): void
    {
        $scenario = new OAuthScenario();
        $tokens = $scenario->exchange($scenario->allow());
        self::assertInstanceOf(IssuedTokens::class, $tokens);
        $connectionId = array_key_first($scenario->tokens->tokens);

        (new RevokeConnectionCommandHandler($scenario->tokens, $scenario->clock))(
            new RevokeConnectionCommand((string)$connectionId, $scenario->userId->toString()),
        );

        self::assertNull((new OAuthAccessTokenVerifier($scenario->tokens, $scenario->clock))->verify($tokens->accessToken, FixedProtectedResources::RESOURCE));
    }

    public function testSomeoneElsesConnectionIsNotFound(): void
    {
        $scenario = new OAuthScenario();
        $scenario->exchange($scenario->allow());

        $this->expectException(ConnectionNotFoundException::class);

        (new RevokeConnectionCommandHandler($scenario->tokens, $scenario->clock))(
            new RevokeConnectionCommand((string)array_key_first($scenario->tokens->tokens), Uuid::uuid4()->toString()),
        );
    }

    public function testCleanupRemovesOldCodesAndRevokedConnections(): void
    {
        $scenario = new OAuthScenario();
        $scenario->exchange($scenario->allow());
        $scenario->allow();
        array_values($scenario->tokens->tokens)[0]->revoke($scenario->clock->now());
        $scenario->clock->modify('+25 hours');

        $deleted = (new CleanupOAuthCommandHandler($scenario->codes, $scenario->tokens, $scenario->clock))(new CleanupOAuthCommand());

        self::assertSame(['codes' => 2, 'tokens' => 1], $deleted);
    }
}
