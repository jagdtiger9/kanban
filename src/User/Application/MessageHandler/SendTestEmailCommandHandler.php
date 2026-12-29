<?php

declare(strict_types=1);

namespace App\User\Application\MessageHandler;

use App\User\Application\Message\Command\SendTestEmailCommand;
use App\User\Application\Service\EmailTemplateResolver;
use App\User\Application\Service\FrontendLinks;
use App\User\Application\Service\GlobalAdminGuard;
use App\User\Application\Service\RegistrationMailer;
use App\User\Domain\Repository\RegistrationSettingsRepository;
use App\User\Domain\ValueObject\EmailTemplateKind;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Sends the saved letter with a harmless link, so the admin sees what users get. */
#[AsMessageHandler]
final class SendTestEmailCommandHandler
{
    public function __construct(
        private RegistrationSettingsRepository $settingsRepository,
        private EmailTemplateResolver $templates,
        private RegistrationMailer $mailer,
        private FrontendLinks $links,
        private GlobalAdminGuard $guard,
    ) {
    }

    public function __invoke(SendTestEmailCommand $command): void
    {
        $this->guard->requireGlobalAdmin(Uuid::fromString($command->actorId));

        $settings = $this->settingsRepository->get();
        $this->mailer->send(
            $this->templates->resolve($settings, EmailTemplateKind::from($command->kind)),
            strtolower(trim($command->email)),
            $this->links->login(),
            $settings->linkTtlHours(),
        );
    }
}
