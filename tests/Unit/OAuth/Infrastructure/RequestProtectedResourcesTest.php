<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Infrastructure;

use App\OAuth\Domain\Exception\OAuthException;
use App\OAuth\Infrastructure\Http\OAuthEndpoints;
use App\OAuth\Infrastructure\Http\RequestProtectedResources;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class RequestProtectedResourcesTest extends TestCase
{
    public function testResourcesAreAbsoluteOnTheRequestHost(): void
    {
        $resources = $this->resources();

        self::assertSame('https://kanban.example/api/mcp', $resources->resolve(null));
        self::assertSame('https://kanban.example/api/mcp', $resources->resolve('https://kanban.example/api/mcp/'));
    }

    public function testAForeignResourceIsAnInvalidTarget(): void
    {
        try {
            $this->resources()->resolve('https://evil.example/api/mcp');
            self::fail('Expected invalid_target');
        } catch (OAuthException $e) {
            self::assertSame(OAuthException::INVALID_TARGET, $e->error);
        }
    }

    public function testMetadataNamesTheEndpointsOnTheRequestHost(): void
    {
        $metadata = OAuthEndpoints::metadata(Request::create('https://kanban.example/.well-known/oauth-authorization-server'));

        self::assertSame('https://kanban.example', $metadata['issuer']);
        self::assertSame('https://kanban.example/oauth/authorize', $metadata['authorization_endpoint']);
        self::assertSame('https://kanban.example/api/oauth/token', $metadata['token_endpoint']);
        self::assertSame('https://kanban.example/api/oauth/register', $metadata['registration_endpoint']);
        self::assertSame(['S256'], $metadata['code_challenge_methods_supported']);
    }

    public function testMetadataForTheMcpPathNamesThatPathAsIssuer(): void
    {
        $metadata = OAuthEndpoints::metadata(Request::create('https://kanban.example/.well-known/openid-configuration/api/mcp'), '/api/mcp');

        self::assertSame('https://kanban.example/api/mcp', $metadata['issuer']);
        self::assertSame('https://kanban.example/api/oauth/register', $metadata['registration_endpoint']);
    }

    private function resources(): RequestProtectedResources
    {
        $stack = new RequestStack();
        $stack->push(Request::create('https://kanban.example/api/oauth/token', 'POST'));

        return new RequestProtectedResources($stack, ['/api/mcp']);
    }
}
