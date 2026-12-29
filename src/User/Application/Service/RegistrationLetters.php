<?php

declare(strict_types=1);

namespace App\User\Application\Service;

use App\User\Domain\Entity\User;
use App\User\Domain\Repository\RegistrationSettingsRepository;
use App\User\Domain\ValueObject\EmailTemplateKind;

/**
 * Letters that carry a fresh token, sent from the worker so the HTTP request never
 * waits on the mailer. The token is written to the user here, so the caller saves the
 * user; a new token makes the previous link stop working.
 */
final readonly class RegistrationLetters
{
    public function __construct(
        private RegistrationSettingsRepository $settingsRepository,
        private EmailTemplateResolver $templates,
        private RegistrationMailer $mailer,
        private FrontendLinks $links,
    ) {
    }

    public function sendConfirmation(User $user): void
    {
        $settings = $this->settingsRepository->get();
        $hours = $settings->linkTtlHours();
        $token = bin2hex(random_bytes(32));
        $user->beginEmailConfirmation(hash('sha256', $token), new \DateTimeImmutable(sprintf('+%d hours', $hours)));

        $this->mailer->send(
            $this->templates->resolve($settings, EmailTemplateKind::Confirmation),
            $user->email(),
            $this->links->confirmEmail($token),
            $hours,
        );
    }

    public function sendPasswordReset(User $user): void
    {
        $settings = $this->settingsRepository->get();
        $hours = $settings->linkTtlHours();
        $token = bin2hex(random_bytes(32));
        $user->beginPasswordReset(hash('sha256', $token), new \DateTimeImmutable(sprintf('+%d hours', $hours)));

        $this->mailer->send(
            $this->templates->resolve($settings, EmailTemplateKind::PasswordReset),
            $user->email(),
            $this->links->resetPassword($token),
            $hours,
        );
    }
}
