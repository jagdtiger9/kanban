<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Doctrine;

use App\User\Domain\Entity\RegistrationSettings;
use App\User\Domain\Repository\RegistrationSettingsRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * @extends ServiceEntityRepository<RegistrationSettings>
 */
#[AsAlias(RegistrationSettingsRepository::class)]
final class DoctrineRegistrationSettingsRepository extends ServiceEntityRepository implements RegistrationSettingsRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RegistrationSettings::class);
    }

    public function get(): RegistrationSettings
    {
        return $this->find(RegistrationSettings::ID) ?? RegistrationSettings::createDefault();
    }

    public function save(RegistrationSettings $settings): void
    {
        $this->getEntityManager()->persist($settings);
    }
}
