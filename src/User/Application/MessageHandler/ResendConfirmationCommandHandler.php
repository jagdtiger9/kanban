<?php

declare(strict_types=1);

namespace App\User\Application\MessageHandler;

use App\User\Application\Message\Command\ResendConfirmationCommand;
use Aljerom\SymfonyBoilerplate\DomainEvents\EventRepositoryInterface;
use App\User\Application\Service\CaptchaVerifier;
use App\User\Application\Service\PublicRequestLimiter;
use App\User\Domain\Event\UserConfirmationRequested;
use App\User\Domain\Repository\RegistrationSettingsRepository;
use App\User\Domain\Repository\UserRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Answers the same whether or not the email is known, so it cannot probe accounts. */
#[AsMessageHandler]
final class ResendConfirmationCommandHandler
{
    public const string ACTION = 'resend_confirmation';

    public function __construct(
        private UserRepository $userRepository,
        private RegistrationSettingsRepository $settingsRepository,
        private PublicRequestLimiter $limiter,
        private CaptchaVerifier $captcha,
        private EventRepositoryInterface $events,
    ) {
    }

    public function __invoke(ResendConfirmationCommand $command): void
    {
        $this->limiter->consume($this->settingsRepository->get()->requestsPerHour());
        $this->captcha->verify($command->captchaToken, self::ACTION);

        $user = $this->userRepository->findByEmail(strtolower(trim($command->email)));
        if ($user === null || $user->isConfirmed() || $user->isDeleted()) {
            return;
        }

        $this->events->append(new UserConfirmationRequested($user->id()->toString()));
    }
}
