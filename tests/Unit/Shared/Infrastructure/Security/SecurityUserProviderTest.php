<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Security;

use App\Shared\Infrastructure\Security\SecurityUser;
use App\Shared\Infrastructure\Security\SecurityUserProvider;
use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class SecurityUserProviderTest extends TestCase
{
    public function testRefreshUserReturnsFreshState(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->confirmAccount();
        $repo = $this->createMock(UserRepository::class);
        $repo->method('findById')->willReturn($user);

        $refreshed = (new SecurityUserProvider($repo))->refreshUser(SecurityUser::fromUser($user));

        self::assertTrue($refreshed->getId()->equals($user->id()));
        self::assertTrue($refreshed->user()->isConfirmed());
    }

    public function testRefreshUserRejectsDeletedUser(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->delete();
        $repo = $this->createMock(UserRepository::class);
        $repo->method('findById')->willReturn($user);

        $this->expectException(UserNotFoundException::class);
        (new SecurityUserProvider($repo))->refreshUser(SecurityUser::fromUser($user));
    }

    public function testRefreshUserRejectsMissingUser(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $repo = $this->createMock(UserRepository::class);
        $repo->method('findById')->willReturn(null);

        $this->expectException(UserNotFoundException::class);
        (new SecurityUserProvider($repo))->refreshUser(SecurityUser::fromUser($user));
    }

    public function testRefreshUserRejectsUnsupportedClass(): void
    {
        $repo = $this->createMock(UserRepository::class);

        $this->expectException(UnsupportedUserException::class);
        (new SecurityUserProvider($repo))->refreshUser(new InMemoryUser('someone', 'hash'));
    }
}
