<?php

declare(strict_types=1);

namespace App\OAuth\Infrastructure\User;

use App\OAuth\Application\Port\AccountEmails;
use App\User\Domain\Repository\UserRepository;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(AccountEmails::class)]
final class UserRepositoryAccountEmails implements AccountEmails
{
    public function __construct(private UserRepository $userRepository)
    {
    }

    public function emailOf(UuidInterface $userId): ?string
    {
        return $this->userRepository->findById($userId)?->email();
    }
}
