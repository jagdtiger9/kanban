<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application;

use App\Shared\Domain\Exception\AccessForbiddenException;
use App\User\Application\Message\Command\CreateUserCommand;
use App\User\Application\MessageHandler\CreateUserCommandHandler;
use App\User\Application\Service\GlobalAdminGuard;
use App\User\Domain\Entity\User;
use App\User\Domain\Exception\UserAlreadyRegisteredException;
use App\User\Domain\Repository\UserRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

final class CreateUserCommandHandlerTest extends TestCase
{
    public function testCreatesAConfirmedUserWithoutAnyEvent(): void
    {
        $actor = $this->globalAdmin();
        $repo = $this->repoWith($actor);
        $repo->method('findByEmail')->willReturn(null);
        $saved = null;
        $repo->expects(self::once())->method('save')->willReturnCallback(
            function (User $user) use (&$saved): void {
                $saved = $user;
            },
        );

        $result = $this->handler($repo)->__invoke(
            new CreateUserCommand(' Bob@Example.COM ', 'secret123', 'Bob', (string)$actor->id())
        );

        self::assertSame($saved, $result);
        self::assertSame('bob@example.com', $result->email());
        self::assertSame('Bob', $result->displayName());
        self::assertSame('hashed', $result->passwordHash());
        self::assertTrue($result->isConfirmed());
        self::assertSame([], $result->releaseEvents());
    }

    public function testRejectsATakenEmail(): void
    {
        $actor = $this->globalAdmin();
        $repo = $this->repoWith($actor);
        $repo->method('findByEmail')->willReturn(User::create(Uuid::uuid4(), 'bob@example.com', 'hash', 'Bob'));
        $repo->expects(self::never())->method('save');

        $this->expectException(UserAlreadyRegisteredException::class);
        $this->handler($repo)->__invoke(
            new CreateUserCommand('bob@example.com', 'secret123', 'Bob', (string)$actor->id())
        );
    }

    public function testPlainUserIsRejected(): void
    {
        $actor = User::create(Uuid::uuid4(), 'plain@example.com', 'hash', 'Plain');
        $repo = $this->repoWith($actor);
        $repo->expects(self::never())->method('save');

        $this->expectException(AccessForbiddenException::class);
        $this->handler($repo)->__invoke(
            new CreateUserCommand('bob@example.com', 'secret123', 'Bob', (string)$actor->id())
        );
    }

    private function handler(UserRepository $repo): CreateUserCommandHandler
    {
        $hasher = $this->createStub(PasswordHasherInterface::class);
        $hasher->method('hash')->willReturn('hashed');
        $factory = $this->createStub(PasswordHasherFactoryInterface::class);
        $factory->method('getPasswordHasher')->willReturn($hasher);

        return new CreateUserCommandHandler($repo, new GlobalAdminGuard($repo), $factory);
    }

    /**
     * @return UserRepository&\PHPUnit\Framework\MockObject\MockObject
     */
    private function repoWith(User $actor): UserRepository
    {
        $repo = $this->createMock(UserRepository::class);
        $repo->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => (string)$id === (string)$actor->id() ? $actor : null,
        );

        return $repo;
    }

    private function globalAdmin(): User
    {
        $user = User::create(Uuid::uuid4(), 'admin@example.com', 'hash', 'Admin');
        $user->promoteToGlobalAdmin();

        return $user;
    }
}
