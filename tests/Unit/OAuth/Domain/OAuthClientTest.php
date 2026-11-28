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
    }
}
