<?php

declare(strict_types=1);

namespace App\User\Application\MessageHandler;

use App\User\Application\Message\Command\ResetEmailTemplateCommand;
use App\User\Application\Service\GlobalAdminGuard;
use App\User\Domain\Repository\RegistrationSettingsRepository;
use App\User\Domain\ValueObject\EmailTemplateKind;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class ResetEmailTemplateCommandHandler
{
    public function __construct(
        private RegistrationSettingsRepository $settingsRepository,
        private GlobalAdminGuard $guard,
    ) {
    }

    public function __invoke(ResetEmailTemplateCommand $command): void
    {
        $this->guard->requireGlobalAdmin(Uuid::fromString($command->actorId));

        $settings = $this->settingsRepository->get();
        $settings->resetEmailTemplate(EmailTemplateKind::from($command->kind));
        $this->settingsRepository->save($settings);
    }
}
