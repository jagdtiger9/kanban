<?php

declare(strict_types=1);

namespace App\UserEvent\Infrastructure\Adapter;

use App\Project\Domain\Repository\ProjectMemberRepository;
use App\UserEvent\Domain\Port\CoMembersProvider;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(CoMembersProvider::class)]
final class CoMembersProviderAdapter implements CoMembersProvider
{
    public function __construct(private ProjectMemberRepository $members)
    {
    }

    public function coMemberIds(UuidInterface $userId): array
    {
        $ids = [];
        foreach ($this->members->findByUser($userId) as $membership) {
            foreach ($this->members->findByProject($membership->projectId()) as $member) {
                $ids[$member->userId()->toString()] = $member->userId();
            }
        }

        return array_values($ids);
    }
}
