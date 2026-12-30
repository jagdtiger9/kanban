<?php

declare(strict_types=1);

namespace App\Chat\Infrastructure\Doctrine;

use App\Chat\Domain\Entity\ChatBoardSettings;
use App\Chat\Domain\Repository\ChatBoardSettingsRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * @extends ServiceEntityRepository<ChatBoardSettings>
 */
#[AsAlias(ChatBoardSettingsRepository::class)]
final class DoctrineChatBoardSettingsRepository extends ServiceEntityRepository implements ChatBoardSettingsRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChatBoardSettings::class);
    }

    public function save(ChatBoardSettings $settings): void
    {
        $this->getEntityManager()->persist($settings);
    }

    public function findByProject(UuidInterface $projectId): ?ChatBoardSettings
    {
        return $this->findOneBy(['projectId' => $projectId]);
    }
}
