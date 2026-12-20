<?php

declare(strict_types=1);

namespace App\User\Application\MessageHandler;

use App\User\Application\Message\Command\UpdatePreferencesCommand;
use App\User\Domain\Entity\User;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\ValueObject\UserPreferences;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class UpdatePreferencesCommandHandler
{
    public function __construct(
        private UserRepository $userRepository,
    ) {
    }

    public function __invoke(UpdatePreferencesCommand $command): User
    {
        $user = $this->userRepository->findById(Uuid::fromString($command->actorId));
        if ($user === null) {
            throw new UserNotFoundException('User not found');
        }

        $user->changePreferences(new UserPreferences(
            notificationsKeepOpen: $command->notificationsKeepOpen,
        ));
        $this->userRepository->save($user);

        return $user;
    }
}
