<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Application;

use App\OAuth\Domain\Entity\OAuthClient;
use App\OAuth\Domain\Repository\OAuthClientRepository;
use Ramsey\Uuid\UuidInterface;

final class InMemoryOAuthClientRepository implements OAuthClientRepository
{
    /** @var array<string, OAuthClient> */
    public array $clients = [];

    public function save(OAuthClient $client): void
    {
        $this->clients[$client->id()->toString()] = $client;
    }

    public function findById(UuidInterface $id): ?OAuthClient
    {
        return $this->clients[$id->toString()] ?? null;
    }

    public function findByIds(array $ids): array
    {
        $found = [];
        foreach ($ids as $id) {
            if (isset($this->clients[$id->toString()])) {
                $found[$id->toString()] = $this->clients[$id->toString()];
            }
        }

        return $found;
    }
}
