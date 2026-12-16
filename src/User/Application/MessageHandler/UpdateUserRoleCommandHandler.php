<?php

declare(strict_types=1);

namespace App\User\Application\MessageHandler;

use App\Shared\Domain\Exception\AccessForbiddenException;
use App\User\Application\Message\Command\UpdateUserRoleCommand;
use App\User\Application\Service\GlobalAdminGuard;
use App\User\Domain\Entity\User;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\ValueObject\UserRole;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class UpdateUserRoleCommandHandler
{
    public function __construct(
        private GlobalAdminGuard $guard,
        private UserRepository $userRepository,
    ) {
    }

    public function __invoke(UpdateUserRoleCommand $command): User
    {
        $actor = $this->guard->requireAdminOrAbove(Uuid::fromString($command->actorId));

        $target = $this->userRepository->findById(Uuid::fromString($command->userId));
        if ($target === null) {
            throw new UserNotFoundException('User not found');
        }

        if ($target->id()->equals(Uuid::fromString($command->actorId))) {
            throw new AccessForbiddenException('You cannot change your own role');
        }

        if ($target->isGlobalAdmin()) {
            throw new AccessForbiddenException('Global admin role can only be changed via CLI');
        }

        $role = UserRole::from($command->role);

        if ($actor->isAdmin() && ($target->isAdmin() || $role === UserRole::ROLE_ADMIN)) {
            throw new AccessForbiddenException('Only global admins can assign or revoke the admin role');
        }

        $target->assignRole($role);
        $this->userRepository->save($target);

        return $target;
    }
}
