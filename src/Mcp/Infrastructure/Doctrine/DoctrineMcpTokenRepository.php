<?php

declare(strict_types=1);

namespace App\Mcp\Infrastructure\Doctrine;

use App\Mcp\Domain\Entity\StoredMcpToken;
use App\Mcp\Domain\Repository\McpTokenRepository;
use App\Mcp\Domain\ValueObject\McpToken;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * @extends ServiceEntityRepository<StoredMcpToken>
 */
#[AsAlias(McpTokenRepository::class)]
final class DoctrineMcpTokenRepository extends ServiceEntityRepository implements McpTokenRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StoredMcpToken::class);
    }

    public function save(McpToken $token): void
    {
        $stored = $this->find($token->userId);
        if ($stored === null) {
            $stored = StoredMcpToken::fromToken($token);
            $this->getEntityManager()->persist($stored);
        } else {
            $stored->replace($token);
        }
    }

    public function findByUser(UuidInterface $userId): ?McpToken
    {
        return $this->find($userId)?->toToken();
    }

    public function remove(UuidInterface $userId): void
    {
        $this->createQueryBuilder('t')
            ->delete()
            ->where('t.userId = :userId')
            ->setParameter('userId', $userId, 'uuid')
            ->getQuery()
            ->execute();
    }
}
