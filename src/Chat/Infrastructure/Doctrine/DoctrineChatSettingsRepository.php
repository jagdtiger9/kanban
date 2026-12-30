<?php

declare(strict_types=1);

namespace App\Chat\Infrastructure\Doctrine;

use App\Chat\Domain\Entity\ChatSettings;
use App\Chat\Domain\Repository\ChatSettingsRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * @extends ServiceEntityRepository<ChatSettings>
 */
#[AsAlias(ChatSettingsRepository::class)]
final class DoctrineChatSettingsRepository extends ServiceEntityRepository implements ChatSettingsRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChatSettings::class);
    }

    public function get(): ChatSettings
    {
        return $this->find(ChatSettings::ID) ?? ChatSettings::createDefault();
    }

    public function save(ChatSettings $settings): void
    {
        $this->getEntityManager()->persist($settings);
    }
}
