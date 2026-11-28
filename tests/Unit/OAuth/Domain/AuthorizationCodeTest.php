<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Domain;

use App\OAuth\Domain\Entity\AuthorizationCode;
use App\OAuth\Domain\Exception\OAuthException;
use App\Tests\Unit\OAuth\Application\Pkce;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class AuthorizationCodeTest extends TestCase
{
    private const string REDIRECT = 'https://claude.ai/api/mcp/auth_callback';
    private const string RESOURCE = 'https://kanban.example/api/mcp';

    private UuidInterface $clientId;
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->clientId = Uuid::uuid4();
        $this->now = new \DateTimeImmutable('2026-11-28 12:00:00');
    }

    public function testRedeemsOnceWithTheRightVerifier(): void
    {
        $code = $this->code();
        $tokenId = Uuid::uuid4();

        $code->redeem($this->clientId, self::REDIRECT, Pkce::VERIFIER, self::RESOURCE, $tokenId, $this->now->modify('+30 seconds'));

        self::assertTrue($code->isUsed());
        self::assertTrue($tokenId->equals($code->tokenId()));
        $this->assertRefused(fn() => $code->redeem($this->clientId, self::REDIRECT, Pkce::VERIFIER, null, Uuid::uuid4(), $this->now));
    }

    public function testExpiresAfterAMinute(): void
    {
        $this->assertRefused(fn() => $this->code()->redeem($this->clientId, self::REDIRECT, Pkce::VERIFIER, null, Uuid::uuid4(), $this->now->modify('+61 seconds')));
    }

    public function testRejectsAnotherClientRedirectOrResource(): void
    {
        $this->assertRefused(fn() => $this->code()->redeem(Uuid::uuid4(), self::REDIRECT, Pkce::VERIFIER, null, Uuid::uuid4(), $this->now));
        $this->assertRefused(fn() => $this->code()->redeem($this->clientId, self::REDIRECT . '2', Pkce::VERIFIER, null, Uuid::uuid4(), $this->now));
        $this->assertRefused(fn() => $this->code()->redeem($this->clientId, self::REDIRECT, Pkce::VERIFIER, 'https://other.example/api/mcp', Uuid::uuid4(), $this->now));
    }

    public function testRejectsAWrongVerifierAndStaysUnused(): void
    {
        $code = $this->code();

        $this->assertRefused(fn() => $code->redeem($this->clientId, self::REDIRECT, 'wrong-verifier-wrong-verifier-wrong-verifier', null, Uuid::uuid4(), $this->now));
        self::assertFalse($code->isUsed());
    }

    private function code(): AuthorizationCode
    {
        return AuthorizationCode::issue('oac_code', $this->clientId, Uuid::uuid4(), self::REDIRECT, Pkce::CHALLENGE, self::RESOURCE, $this->now);
    }

    private function assertRefused(callable $redeem): void
    {
        try {
            $redeem();
            self::fail('Expected invalid_grant');
        } catch (OAuthException $e) {
            self::assertSame(OAuthException::INVALID_GRANT, $e->error);
        }
    }
}
