<?php

declare(strict_types=1);

namespace App\User\Application\MessageHandler;

use App\User\Application\Message\Command\ResetPasswordWithTokenCommand;
use App\User\Domain\Entity\User;
use App\User\Domain\Exception\PasswordResetTokenInvalidException;
use App\User\Domain\Repository\UserRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

#[AsMessageHandler]
final class ResetPasswordWithTokenCommandHandler
{
    public function __construct(
        private UserRepository $userRepository,
        private PasswordHasherFactoryInterface $passwordHasherFactory,
    ) {
    }

    public function __invoke(ResetPasswordWithTokenCommand $command): void
    {
        $tokenHash = hash('sha256', trim($command->token));
        $user = $this->userRepository->findByPasswordResetTokenHash($tokenHash);
        if ($user === null || $user->isDeleted()) {
            throw new PasswordResetTokenInvalidException('This password reset link is invalid or has already been used.');
        }

        $passwordHash = $this->passwordHasherFactory
            ->getPasswordHasher(User::class)
            ->hash($command->password);

        $user->resetPasswordWithToken($tokenHash, $passwordHash, new \DateTimeImmutable());
        $this->userRepository->save($user);
    }
}
