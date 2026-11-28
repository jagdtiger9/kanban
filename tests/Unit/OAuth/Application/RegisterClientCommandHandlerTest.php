<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Application;

use App\OAuth\Application\Message\Command\RegisterClientCommand;
use App\OAuth\Application\MessageHandler\RegisterClientCommandHandler;
use App\OAuth\Domain\Exception\OAuthException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class RegisterClientCommandHandlerTest extends TestCase
{
    public function testRegistersAPublicClient(): void
    {
        $clients = new InMemoryOAuthClientRepository();

        $response = (new RegisterClientCommandHandler($clients, new MockClock()))(
            new RegisterClientCommand('ChatGPT', ['https://chatgpt.com/connector_platform_oauth_redirect']),
        );

        self::assertCount(1, $clients->clients);
        self::assertArrayHasKey((string)$response['client_id'], $clients->clients);
        self::assertSame('none', $response['token_endpoint_auth_method']);
        self::assertSame(['https://chatgpt.com/connector_platform_oauth_redirect'], $response['redirect_uris']);
    }

    public function testRefusesBadRedirectUrisAndStoresNothing(): void
    {
        $clients = new InMemoryOAuthClientRepository();

        try {
            (new RegisterClientCommandHandler($clients, new MockClock()))(new RegisterClientCommand('Evil', ['http://evil.example/cb']));
            self::fail('Expected a refusal');
        } catch (OAuthException $e) {
            self::assertSame(OAuthException::INVALID_REDIRECT_URI, $e->error);
        }
        self::assertSame([], $clients->clients);
    }
}
