<?php

declare(strict_types=1);

namespace App\Mcp\Domain\Entity;

use App\Mcp\Domain\ValueObject\McpToken;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * The user's manual knb_ token: one row per user, a new token overwrites it. Only the
 * secret's hash is kept. No foreign key to users: Mcp does not tie itself to other
 * modules' tables.
 */
#[ORM\Entity]
#[ORM\Table(name: 'mcp_tokens')]
final class StoredMcpToken
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private UuidInterface $userId;

    #[ORM\Column(length: 64)]
    private string $secretHash;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private \DateTimeImmutable $createdAt;

    private function __construct(UuidInterface $userId, string $secretHash, \DateTimeImmutable $expiresAt, \DateTimeImmutable $createdAt)
    {
        $this->userId = $userId;
        $this->secretHash = $secretHash;
        $this->expiresAt = $expiresAt;
        $this->createdAt = $createdAt;
    }

    public static function fromToken(McpToken $token): self
    {
        return new self($token->userId, $token->secretHash, $token->expiresAt, new \DateTimeImmutable());
    }

    /** A newly issued token replaces the old one in the same row. */
    public function replace(McpToken $token): void
    {
        if (!$token->userId->equals($this->userId)) {
            throw new \InvalidArgumentException('A token can only replace a token of the same user');
        }
        $this->secretHash = $token->secretHash;
        $this->expiresAt = $token->expiresAt;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function toToken(): McpToken
    {
        return new McpToken($this->userId, $this->secretHash, $this->expiresAt);
    }

    public function userId(): UuidInterface
    {
        return $this->userId;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
