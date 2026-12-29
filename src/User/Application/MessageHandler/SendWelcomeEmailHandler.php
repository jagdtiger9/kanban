<?php

declare(strict_types=1);

namespace App\User\Application\MessageHandler;

use App\User\Application\Service\EmailTemplateResolver;
use App\User\Application\Service\FrontendLinks;
use App\User\Application\Service\RegistrationMailer;
use App\User\Domain\Event\UserEmailConfirmed;
use App\User\Domain\Repository\RegistrationSettingsRepository;
use App\User\Domain\ValueObject\EmailTemplateKind;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

final class SendWelcomeEmailHandler
{
    public function __construct(
        private RegistrationSettingsRepository $settingsRepository,
        private EmailTemplateResolver $templates,
        private RegistrationMailer $mailer,
        private FrontendLinks $links,
    ) {
    }

    #[AsMessageHandler]
    public function onUserEmailConfirmed(UserEmailConfirmed $event): void
    {
        $settings = $this->settingsRepository->get();

        $this->mailer->send(
            $this->templates->resolve($settings, EmailTemplateKind::Welcome),
            $event->email,
            $this->links->login(),
            $settings->linkTtlHours(),
        );
    }
}
