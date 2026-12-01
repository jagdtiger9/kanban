<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mcp\Domain;

use App\Mcp\Domain\Entity\StoredMcpToken;
use App\Mcp\Domain\ValueObject\McpToken;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class StoredMcpTokenTest extends TestCase
{
    public function testKeepsTheToken(): void
    {
        $token = new McpToken(Uuid::uuid4(), McpToken::hashSecret('secret'), new \DateTimeImmutable('2026-12-01T10:00:00+00:00'));

        $restored = StoredMcpToken::fromToken($token)->toToken();

        self::assertTrue($restored->userId->equals($token->userId));
        self::assertSame($token->secretHash, $restored->secretHash);
        self::assertEquals($token->expiresAt, $restored->expiresAt);
    }

    public function testNewTokenReplacesTheOldOne(): void
    {
        $userId = Uuid::uuid4();
        $stored = StoredMcpToken::fromToken(new McpToken($userId, McpToken::hashSecret('old'), new \DateTimeImmutable('2026-12-01')));

        $stored->replace(new McpToken($userId, McpToken::hashSecret('new'), new \DateTimeImmutable('2027-01-01')));

        self::assertTrue($stored->toToken()->matches('new', new \DateTimeImmutable('2026-12-15')));
        self::assertFalse($stored->toToken()->matches('old', new \DateTimeImmutable('2026-11-30')));
    }

    public function testTokenOfAnotherUserCannotReplace(): void
    {
        $stored = StoredMcpToken::fromToken(new McpToken(Uuid::uuid4(), McpToken::hashSecret('a'), new \DateTimeImmutable('2026-12-01')));

        $this->expectException(\InvalidArgumentException::class);
        $stored->replace(new McpToken(Uuid::uuid4(), McpToken::hashSecret('b'), new \DateTimeImmutable('2026-12-01')));
    }
}
