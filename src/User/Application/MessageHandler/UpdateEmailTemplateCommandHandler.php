<?php

declare(strict_types=1);

namespace App\User\Application\MessageHandler;

use App\User\Application\Message\Command\UpdateEmailTemplateCommand;
use App\User\Application\Service\GlobalAdminGuard;
use App\User\Domain\Repository\RegistrationSettingsRepository;
use App\User\Domain\ValueObject\EmailTemplate;
use App\User\Domain\ValueObject\EmailTemplateKind;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class UpdateEmailTemplateCommandHandler
{
    public function __construct(
        private RegistrationSettingsRepository $settingsRepository,
        private GlobalAdminGuard $guard,
    ) {
    }

    public function __invoke(UpdateEmailTemplateCommand $command): void
    {
        $this->guard->requireGlobalAdmin(Uuid::fromString($command->actorId));

        $settings = $this->settingsRepository->get();
        $settings->setEmailTemplate(
            EmailTemplateKind::from($command->kind),
            new EmailTemplate($command->subject, $command->markdown, $command->html),
        );
        $this->settingsRepository->save($settings);
    }
}
