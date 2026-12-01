<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Domain;

use App\OAuth\Domain\Entity\OAuthClient;
use App\OAuth\Domain\Exception\OAuthException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class OAuthClientTest extends TestCase
{
    public function testRegistersWithExactRedirectUris(): void
    {
        $client = OAuthClient::register(Uuid::uuid4(), ' Claude ', ['https://claude.ai/api/mcp/auth_callback', 'http://localhost:3118/callback'], new \DateTimeImmutable());

        self::assertSame('Claude', $client->name());
        self::assertTrue($client->allowsRedirectUri('https://claude.ai/api/mcp/auth_callback'));
        self::assertTrue($client->allowsRedirectUri('http://localhost:3118/callback'));
        self::assertFalse($client->allowsRedirectUri('https://claude.ai/api/mcp/auth_callback/x'));
    }

    /**
     * @param list<string> $uris
     */
    #[DataProvider('goodRedirectUris')]
    public function testAcceptsUnambiguousRedirectUris(array $uris): void
    {
        $client = OAuthClient::register(Uuid::uuid4(), 'App', $uris, new \DateTimeImmutable());

        self::assertTrue($client->allowsRedirectUri($uris[0]));
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function goodRedirectUris(): iterable
    {
        yield 'https name with path and query' => [['https://chatgpt.com/connector_platform_oauth_redirect?x=1']];
        yield 'https name with port' => [['https://a.example:8443/cb']];
        yield 'https dotted IPv4' => [['https://203.0.113.7/cb']];
        yield 'http localhost' => [['http://localhost:33418/callback']];
        yield 'http 127.0.0.1' => [['http://127.0.0.1:5000/cb']];
        yield 'http IPv6 loopback' => [['http://[::1]:5000/cb']];
        yield 'digits inside a name' => [['https://1password.example/cb']];
    }

    public function testAnAddressRegisteredUnderOlderRulesIsNoLongerAllowed(): void
    {
        $client = OAuthClient::register(Uuid::uuid4(), 'App', ['https://a.example/cb'], new \DateTimeImmutable());
        // a row stored before the rules got stricter
        (fn() => $this->redirectUris = ['https://2130706433/cb'])->call($client);

        self::assertFalse($client->allowsRedirectUri('https://2130706433/cb'));
    }

    public function testEmptyNameGetsAPlaceholder(): void
    {
        self::assertSame('Unnamed application', OAuthClient::register(Uuid::uuid4(), '', ['https://a.example/cb'], new \DateTimeImmutable())->name());
    }

    /**
     * @param array<mixed> $uris
     */
    #[DataProvider('badRedirectUris')]
    public function testRejectsUnsafeRedirectUris(array $uris): void
    {
        try {
            OAuthClient::register(Uuid::uuid4(), 'App', $uris, new \DateTimeImmutable());
            self::fail('Expected a refusal');
        } catch (OAuthException $e) {
            self::assertSame(OAuthException::INVALID_REDIRECT_URI, $e->error);
        }
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function badRedirectUris(): iterable
    {
        yield 'none' => [[]];
        yield 'plain http on a public host' => [['http://evil.example/cb']];
        yield 'fragment' => [['https://a.example/cb#x']];
        yield 'custom scheme' => [['javascript:alert(1)']];
        yield 'not a string' => [[42]];
        yield 'relative' => [['/callback']];
        yield 'backslash in the authority' => [['https://good.example\\@evil.example/cb']];
        yield 'user info' => [['https://good.example@evil.example/cb']];
        yield 'user and password' => [['https://user:pass@a.example/cb']];
        yield 'no double slash' => [['https:a.example/cb']];
        yield 'space' => [['https://a.example/c b']];
        yield 'control character' => [["https://a.example/cb\t"]];
        yield 'non-ASCII host' => [['https://аpple.example/cb']];
        yield 'underscore in host' => [['https://a_b.example/cb']];
        yield 'http loopback with user info' => [['http://localhost@evil.example/cb']];
        yield 'trailing newline' => [["https://a.example/cb\n"]];
        yield 'decimal IPv4 shorthand' => [['https://2130706433/cb']];
        yield 'hex IPv4 shorthand' => [['https://0x7f.1/cb']];
        yield 'short IPv4' => [['https://127.1/cb']];
        yield 'IPv4 with leading zeros' => [['https://127.000.000.001/cb']];
        yield 'numeric last label' => [['https://a.example.123/cb']];
        yield 'trailing dot' => [['https://a.example./cb']];
        yield 'empty label' => [['https://a..example/cb']];
        yield 'port with leading zero' => [['https://a.example:0443/cb']];
        yield 'port out of range' => [['https://a.example:70000/cb']];
        yield 'empty port' => [['https://a.example:/cb']];
        yield 'other IPv6' => [['https://[::2]/cb']];
        yield 'percent-encoded host' => [['https://a%2eexample/cb']];
        yield 'http on a private address' => [['http://192.168.1.10/cb']];
    }
}
