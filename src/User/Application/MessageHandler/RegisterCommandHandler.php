<?php

declare(strict_types=1);

namespace App\User\Application\MessageHandler;

use App\User\Application\Message\Command\RegisterCommand;
use Aljerom\SymfonyBoilerplate\DomainEvents\EventRepositoryInterface;
use App\User\Application\Service\CaptchaVerifier;
use App\User\Application\Service\PublicRequestLimiter;
use App\User\Domain\Entity\User;
use App\User\Domain\Event\UserConfirmationRequested;
use App\User\Domain\Event\UserRegistered;
use App\User\Domain\Exception\UserAlreadyRegisteredException;
use App\User\Domain\Repository\RegistrationSettingsRepository;
use App\User\Domain\Repository\UserRepository;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

#[AsMessageHandler]
final class RegisterCommandHandler
{
    public const string ACTION = 'register';

    public function __construct(
        private UserRepository $userRepository,
        private RegistrationSettingsRepository $settingsRepository,
        private PasswordHasherFactoryInterface $passwordHasherFactory,
        private PublicRequestLimiter $limiter,
        private CaptchaVerifier $captcha,
        private EventRepositoryInterface $events,
    ) {
    }

    /**
     * Registering an unconfirmed email again only resends the letter: the password stays,
     * otherwise anyone could set the password of an account they cannot confirm.
     */
    public function __invoke(RegisterCommand $command): User
    {
        $this->limiter->consume($this->settingsRepository->get()->requestsPerHour());
        $this->captcha->verify($command->captchaToken, self::ACTION);

        $email = strtolower(trim($command->email));
        $existing = $this->userRepository->findByEmail($email);
        if ($existing !== null) {
            if ($existing->isConfirmed() || $existing->isDeleted()) {
                throw new UserAlreadyRegisteredException('This email is already registered.');
            }
            $this->events->append(new UserConfirmationRequested($existing->id()->toString()));

            return $existing;
        }

        $passwordHash = $this->passwordHasherFactory
            ->getPasswordHasher(User::class)
            ->hash($command->password);

        $user = User::create(Uuid::uuid4(), $email, $passwordHash, User::displayNameFromEmail($email));
        $user->recordEvent(new UserRegistered(
            $user->id()->toString(),
            $user->email(),
            $user->displayName(),
        ));
        $this->userRepository->save($user);

        return $user;
    }
}
