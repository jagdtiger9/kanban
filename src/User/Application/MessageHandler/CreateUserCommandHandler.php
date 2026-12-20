<?php

declare(strict_types=1);

namespace App\User\Application\MessageHandler;

use App\User\Application\Message\Command\CreateUserCommand;
use App\User\Application\Service\GlobalAdminGuard;
use App\User\Domain\Entity\User;
use App\User\Domain\Exception\UserAlreadyRegisteredException;
use App\User\Domain\Repository\UserRepository;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

#[AsMessageHandler]
final class CreateUserCommandHandler
{
    public function __construct(
        private UserRepository $userRepository,
        private GlobalAdminGuard $globalAdminGuard,
        private PasswordHasherFactoryInterface $passwordHasherFactory,
    ) {
    }

    public function __invoke(CreateUserCommand $command): User
    {
        $this->globalAdminGuard->requireGlobalAdmin(Uuid::fromString($command->actorId));

        $email = strtolower(trim($command->email));
        if ($this->userRepository->findByEmail($email) !== null) {
            throw new UserAlreadyRegisteredException('User already registered');
        }

        $passwordHash = $this->passwordHasherFactory
            ->getPasswordHasher(User::class)
            ->hash($command->password);

        // No UserRegistered event: that one sends the confirmation email.
        $user = User::create(Uuid::uuid4(), $email, $passwordHash, $command->displayName);
        $user->confirmAccount();
        $this->userRepository->save($user);

        return $user;
    }
}
