<?php

declare(strict_types=1);

namespace App\User\Application\MessageHandler;

use App\User\Application\Message\Command\UpdateRegistrationSettingsCommand;
use App\User\Application\Service\GlobalAdminGuard;
use App\User\Domain\Repository\RegistrationSettingsRepository;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class UpdateRegistrationSettingsCommandHandler
{
    public function __construct(
        private RegistrationSettingsRepository $settingsRepository,
        private GlobalAdminGuard $guard,
    ) {
    }

    public function __invoke(UpdateRegistrationSettingsCommand $command): void
    {
        $this->guard->requireGlobalAdmin(Uuid::fromString($command->actorId));

        if ($command->requestsPerHour === null || $command->linkTtlHours === null || $command->unconfirmedTtlHours === null) {
            throw new \LogicException('Registration settings must be validated before reaching the handler');
        }

        $settings = $this->settingsRepository->get();
        $settings->update($command->requestsPerHour, $command->linkTtlHours, $command->unconfirmedTtlHours);
        $this->settingsRepository->save($settings);
    }
}
