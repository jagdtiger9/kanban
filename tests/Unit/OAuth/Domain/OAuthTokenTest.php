<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Domain;

use App\OAuth\Domain\Entity\OAuthToken;
use App\OAuth\Domain\Exception\OAuthException;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class OAuthTokenTest extends TestCase
{
    private const string RESOURCE = 'https://kanban.example/api/mcp';

    private UuidInterface $clientId;
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->clientId = Uuid::uuid4();
        $this->now = new \DateTimeImmutable('2026-11-28 12:00:00');
    }

    public function testAccessIsLimitedToAnHourAndTheResource(): void
    {
        $token = $this->token();

        self::assertTrue($token->allowsAccess(self::RESOURCE, $this->now->modify('+59 minutes')));
        self::assertFalse($token->allowsAccess(self::RESOURCE, $this->now->modify('+61 minutes')));
        self::assertFalse($token->allowsAccess('https://kanban.example/api/other', $this->now));
    }

    public function testRotationRenewsAccessAndKeepsTheConnection(): void
    {
        $token = $this->token();
        $later = $this->now->modify('+2 hours');

        $token->rotate($this->clientId, null, 'oat_new', 'ort_new', $later);

        self::assertTrue($token->allowsAccess(self::RESOURCE, $later->modify('+30 minutes')));
        self::assertEquals($this->now, $token->createdAt());
    }

    public function testRotationIsRefusedWhenRevokedExpiredOrForAnotherClient(): void
    {
        $this->assertRefused(fn() => $this->token()->rotate(Uuid::uuid4(), null, 'a', 'b', $this->now));
        $this->assertRefused(fn() => $this->token()->rotate($this->clientId, null, 'a', 'b', $this->now->modify('+91 days')));

        $revoked = $this->token();
        $revoked->revoke($this->now);
        $this->assertRefused(fn() => $revoked->rotate($this->clientId, null, 'a', 'b', $this->now));
        self::assertFalse($revoked->allowsAccess(self::RESOURCE, $this->now));
        self::assertFalse($revoked->isActive($this->now));
    }

    public function testTouchWritesAtMostOncePerMinute(): void
    {
        $token = $this->token();

        self::assertTrue($token->touch($this->now));
        self::assertFalse($token->touch($this->now->modify('+30 seconds')));
        self::assertTrue($token->touch($this->now->modify('+61 seconds')));
    }

    private function token(): OAuthToken
    {
        return OAuthToken::issue(Uuid::uuid4(), $this->clientId, Uuid::uuid4(), self::RESOURCE, 'oat_a', 'ort_r', $this->now);
    }

    private function assertRefused(callable $rotate): void
    {
        try {
            $rotate();
            self::fail('Expected invalid_grant');
        } catch (OAuthException $e) {
            self::assertSame(OAuthException::INVALID_GRANT, $e->error);
        }
    }
}
