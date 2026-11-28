<?php

declare(strict_types=1);

namespace App\OAuth\Domain\Repository;

use App\OAuth\Domain\Entity\OAuthClient;
use Ramsey\Uuid\UuidInterface;

interface OAuthClientRepository
{
    public function save(OAuthClient $client): void;

    public function findById(UuidInterface $id): ?OAuthClient;

    /**
     * @param list<UuidInterface> $ids
     *
     * @return array<string, OAuthClient> keyed by id string
     */
    public function findByIds(array $ids): array;
}
