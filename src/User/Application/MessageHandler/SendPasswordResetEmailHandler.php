<?php

declare(strict_types=1);

namespace App\User\Application\MessageHandler;

use App\User\Application\Service\RegistrationLetters;
use App\User\Domain\Event\UserPasswordResetRequested;
use App\User\Domain\Repository\UserRepository;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

final class SendPasswordResetEmailHandler
{
    public function __construct(
        private UserRepository $userRepository,
        private RegistrationLetters $letters,
    ) {
    }

    #[AsMessageHandler]
    public function onUserPasswordResetRequested(UserPasswordResetRequested $event): void
    {
        $user = $this->userRepository->findById(Uuid::fromString($event->userId));
        if ($user === null || $user->isDeleted()) {
            return;
        }

        $this->letters->sendPasswordReset($user);
        $this->userRepository->save($user);
    }
}
