<?php

declare(strict_types=1);

namespace App\OAuth\Infrastructure\Doctrine;

use App\OAuth\Domain\Entity\OAuthClient;
use App\OAuth\Domain\Repository\OAuthClientRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * @extends ServiceEntityRepository<OAuthClient>
 */
#[AsAlias(OAuthClientRepository::class)]
final class DoctrineOAuthClientRepository extends ServiceEntityRepository implements OAuthClientRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OAuthClient::class);
    }

    public function save(OAuthClient $client): void
    {
        $em = $this->getEntityManager();
        $em->persist($client);
        $em->flush();
    }

    public function findById(UuidInterface $id): ?OAuthClient
    {
        return $this->find($id);
    }

    public function findByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        /** @var list<OAuthClient> $clients */
        $clients = $this->createQueryBuilder('c')
            ->where('c.id IN (:ids)')
            ->setParameter('ids', array_values(array_unique(array_map(static fn(UuidInterface $id): string => $id->toString(), $ids))))
            ->getQuery()
            ->getResult();

        $byId = [];
        foreach ($clients as $client) {
            $byId[$client->id()->toString()] = $client;
        }

        return $byId;
    }
}
