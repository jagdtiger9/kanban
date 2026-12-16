<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application;

use App\Shared\Domain\Exception\AccessForbiddenException;
use App\User\Application\Message\Command\UpdateUserRoleCommand;
use App\User\Application\MessageHandler\UpdateUserRoleCommandHandler;
use App\User\Application\Service\GlobalAdminGuard;
use App\User\Domain\Entity\User;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\ValueObject\UserRole;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class UpdateUserRoleCommandHandlerTest extends TestCase
{
    /**
     * @param array<string, User> $usersByUuid
     *
     * @return array{UpdateUserRoleCommandHandler, UserRepository}
     */
    private function handlerWith(array $usersByUuid): array
    {
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            static fn(UuidInterface $id): ?User => $usersByUuid[$id->toString()] ?? null,
        );

        return [new UpdateUserRoleCommandHandler(new GlobalAdminGuard($userRepository), $userRepository), $userRepository];
    }

    private function user(string $email): User
    {
        return User::create(Uuid::uuid4(), $email, 'hash', 'Name');
    }

    public function testUnknownTargetThrowsNotFound(): void
    {
        $actor = $this->user('admin@example.com');
        $actor->promoteToGlobalAdmin();

        [$handler, $repository] = $this->handlerWith([$actor->id()->toString() => $actor]);
        $repository->expects(self::never())->method('save');

        $this->expectException(UserNotFoundException::class);

        $handler(new UpdateUserRoleCommand((string)Uuid::uuid4(), UserRole::ROLE_USER->value, $actor->id()->toString()));
    }

    public function testGlobalAdminPromotesUserToAdmin(): void
    {
        $actor = $this->user('admin@example.com');
        $actor->promoteToGlobalAdmin();
        $target = $this->user('user@example.com');

        [$handler, $repository] = $this->handlerWith([
            $actor->id()->toString() => $actor,
            $target->id()->toString() => $target,
        ]);
        $repository->expects(self::once())->method('save')->with($target);

        $result = $handler(new UpdateUserRoleCommand($target->id()->toString(), UserRole::ROLE_ADMIN->value, $actor->id()->toString()));

        self::assertSame($target, $result);
        self::assertTrue($result->isAdmin());
        self::assertContains(UserRole::ROLE_ADMIN->value, $result->roles());
    }

    public function testGlobalAdminSetsModerator(): void
    {
        $actor = $this->user('admin@example.com');
        $actor->promoteToGlobalAdmin();
        $target = $this->user('user@example.com');

        [$handler] = $this->handlerWith([
            $actor->id()->toString() => $actor,
            $target->id()->toString() => $target,
        ]);

        $result = $handler(new UpdateUserRoleCommand($target->id()->toString(), UserRole::ROLE_MODERATOR->value, $actor->id()->toString()));

        self::assertTrue($result->isModerator());
    }

    public function testGlobalAdminDemotesAdminToUser(): void
    {
        $actor = $this->user('admin@example.com');
        $actor->promoteToGlobalAdmin();
        $target = $this->user('admin2@example.com');
        $target->assignRole(UserRole::ROLE_ADMIN);

        [$handler] = $this->handlerWith([
            $actor->id()->toString() => $actor,
            $target->id()->toString() => $target,
        ]);

        $result = $handler(new UpdateUserRoleCommand($target->id()->toString(), UserRole::ROLE_USER->value, $actor->id()->toString()));

        self::assertFalse($result->isAdmin());
        self::assertSame(UserRole::ROLE_USER, $result->role());
    }

    public function testAdminPromotesUserToModerator(): void
    {
        $actor = $this->user('admin@example.com');
        $actor->assignRole(UserRole::ROLE_ADMIN);
        $target = $this->user('user@example.com');

        [$handler] = $this->handlerWith([
            $actor->id()->toString() => $actor,
            $target->id()->toString() => $target,
        ]);

        $result = $handler(new UpdateUserRoleCommand($target->id()->toString(), UserRole::ROLE_MODERATOR->value, $actor->id()->toString()));

        self::assertTrue($result->isModerator());
    }

    public function testAdminDemotesModeratorToUser(): void
    {
        $actor = $this->user('admin@example.com');
        $actor->assignRole(UserRole::ROLE_ADMIN);
        $target = $this->user('mod@example.com');
        $target->assignRole(UserRole::ROLE_MODERATOR);

        [$handler] = $this->handlerWith([
            $actor->id()->toString() => $actor,
            $target->id()->toString() => $target,
        ]);

        $result = $handler(new UpdateUserRoleCommand($target->id()->toString(), UserRole::ROLE_USER->value, $actor->id()->toString()));

        self::assertSame(UserRole::ROLE_USER, $result->role());
    }

    public function testAdminCannotAssignAdminRole(): void
    {
        $actor = $this->user('admin@example.com');
        $actor->assignRole(UserRole::ROLE_ADMIN);
        $target = $this->user('user@example.com');

        [$handler, $repository] = $this->handlerWith([
            $actor->id()->toString() => $actor,
            $target->id()->toString() => $target,
        ]);
        $repository->expects(self::never())->method('save');

        $this->expectException(AccessForbiddenException::class);

        $handler(new UpdateUserRoleCommand($target->id()->toString(), UserRole::ROLE_ADMIN->value, $actor->id()->toString()));
    }

    public function testAdminCannotChangeAdminTarget(): void
    {
        $actor = $this->user('admin@example.com');
        $actor->assignRole(UserRole::ROLE_ADMIN);
        $target = $this->user('admin2@example.com');
        $target->assignRole(UserRole::ROLE_ADMIN);

        [$handler, $repository] = $this->handlerWith([
            $actor->id()->toString() => $actor,
            $target->id()->toString() => $target,
        ]);
        $repository->expects(self::never())->method('save');

        $this->expectException(AccessForbiddenException::class);

        $handler(new UpdateUserRoleCommand($target->id()->toString(), UserRole::ROLE_USER->value, $actor->id()->toString()));
    }

    public function testAdminCannotChangeGlobalAdminTarget(): void
    {
        $actor = $this->user('admin@example.com');
        $actor->assignRole(UserRole::ROLE_ADMIN);
        $target = $this->user('root@example.com');
        $target->promoteToGlobalAdmin();

        [$handler, $repository] = $this->handlerWith([
            $actor->id()->toString() => $actor,
            $target->id()->toString() => $target,
        ]);
        $repository->expects(self::never())->method('save');

        $this->expectException(AccessForbiddenException::class);

        $handler(new UpdateUserRoleCommand($target->id()->toString(), UserRole::ROLE_USER->value, $actor->id()->toString()));
    }

    public function testGlobalAdminCannotChangeGlobalAdminTarget(): void
    {
        $actor = $this->user('admin@example.com');
        $actor->promoteToGlobalAdmin();
        $target = $this->user('root@example.com');
        $target->promoteToGlobalAdmin();

        [$handler, $repository] = $this->handlerWith([
            $actor->id()->toString() => $actor,
            $target->id()->toString() => $target,
        ]);
        $repository->expects(self::never())->method('save');

        $this->expectException(AccessForbiddenException::class);

        $handler(new UpdateUserRoleCommand($target->id()->toString(), UserRole::ROLE_USER->value, $actor->id()->toString()));
    }

    public function testSelfChangeForbidden(): void
    {
        $actor = $this->user('admin@example.com');
        $actor->promoteToGlobalAdmin();

        [$handler, $repository] = $this->handlerWith([$actor->id()->toString() => $actor]);
        $repository->expects(self::never())->method('save');

        $this->expectException(AccessForbiddenException::class);

        $handler(new UpdateUserRoleCommand($actor->id()->toString(), UserRole::ROLE_MODERATOR->value, $actor->id()->toString()));
    }

    public function testPlainUserActorForbidden(): void
    {
        $actor = $this->user('user@example.com');
        $target = $this->user('other@example.com');

        [$handler, $repository] = $this->handlerWith([
            $actor->id()->toString() => $actor,
            $target->id()->toString() => $target,
        ]);
        $repository->expects(self::never())->method('save');

        $this->expectException(AccessForbiddenException::class);

        $handler(new UpdateUserRoleCommand($target->id()->toString(), UserRole::ROLE_MODERATOR->value, $actor->id()->toString()));
    }

    public function testGlobalAdminRoleRejectedByEntity(): void
    {
        $actor = $this->user('admin@example.com');
        $actor->promoteToGlobalAdmin();
        $target = $this->user('user@example.com');

        [$handler, $repository] = $this->handlerWith([
            $actor->id()->toString() => $actor,
            $target->id()->toString() => $target,
        ]);
        $repository->expects(self::never())->method('save');

        $this->expectException(\DomainException::class);

        $handler(new UpdateUserRoleCommand($target->id()->toString(), UserRole::ROLE_GLOBAL_ADMIN->value, $actor->id()->toString()));
    }
}
