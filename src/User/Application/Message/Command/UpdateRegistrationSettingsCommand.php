<?php

declare(strict_types=1);

namespace App\User\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;
use App\User\Domain\Entity\RegistrationSettings;
use Symfony\Component\Validator\Constraints as Assert;

final class UpdateRegistrationSettingsCommand implements Command
{
    public function __construct(
        #[Assert\Range(min: 1, max: RegistrationSettings::MAX_REQUESTS_PER_HOUR)]
        public int $requestsPerHour,
        #[Assert\Range(min: 1, max: RegistrationSettings::MAX_TTL_HOURS)]
        public int $linkTtlHours,
        #[Assert\Range(min: 1, max: RegistrationSettings::MAX_TTL_HOURS)]
        public int $unconfirmedTtlHours,
        public string $actorId = '',
    ) {
    }
}
