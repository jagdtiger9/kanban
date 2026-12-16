<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application;

use App\Board\Domain\Entity\Card;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\CardViewRepository;
use App\Board\Domain\Repository\ProjectViewRepository;
use App\Mcp\Domain\Repository\McpTokenRepository;
use App\OAuth\Domain\Entity\OAuthToken;
use App\OAuth\Domain\Repository\AuthorizationCodeRepository;
use App\OAuth\Domain\Repository\OAuthTokenRepository;
use App\OAuth\Domain\ValueObject\OAuthSecret;
use App\Project\Domain\Entity\ProjectMember;
use App\Project\Domain\Enum\MemberRole;
use App\Project\Domain\Repository\ProjectMemberRepository;
use App\Shared\Domain\Exception\AccessForbiddenException;
use App\User\Application\Message\Command\DeleteUserCommand;
use App\User\Application\MessageHandler\DeleteUserCommandHandler;
use App\User\Application\Service\GlobalAdminGuard;
use App\User\Domain\Entity\User;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\ValueObject\UserRole;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class DeleteUserCommandHandlerTest extends TestCase
{
    public function testDeletesUserAndCleansUpAllContent(): void
    {
        $actor = $this->globalAdmin();
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->changeAvatar('avatar/alice.png');
        $user->beginTelegramLinkToken(str_repeat('a', 64), new \DateTimeImmutable('+24 hours'));

        $card = Card::create(Uuid::uuid4(), Uuid::uuid4(), Uuid::uuid4(), 'Title', '', 0);
        $card->assign($user, $actor->id());

        $member = ProjectMember::create(Uuid::uuid4(), Uuid::uuid4(), $user->id(), MemberRole::Member);
        $token = OAuthToken::issue(
            Uuid::uuid4(),
            Uuid::uuid4(),
            $user->id(),
            'kanban',
            'access',
            OAuthSecret::generateRefresh(OAuthSecret::generateRefreshFamily()),
            new \DateTimeImmutable(),
        );

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => match ((string)$id) {
                (string)$actor->id() => $actor,
                (string)$user->id() => $user,
                default => null,
            },
        );
        $userRepository->expects(self::once())->method('save')->with($user);

        $projectMemberRepository = $this->createMock(ProjectMemberRepository::class);
        $projectMemberRepository->method('findByUser')->willReturn([$member]);
        $projectMemberRepository->expects(self::once())->method('remove')->with($member);

        $cardRepository = $this->createMock(CardRepository::class);
        $cardRepository->method('findByAssignee')->willReturn([$card]);
        $cardRepository->expects(self::once())->method('save')->with($card);

        $cardViewRepository = $this->createMock(CardViewRepository::class);
        $cardViewRepository->expects(self::once())->method('deleteByUser')
            ->with(self::callback(static fn(UuidInterface $id): bool => $id->equals($user->id())));

        $projectViewRepository = $this->createMock(ProjectViewRepository::class);
        $projectViewRepository->expects(self::once())->method('deleteByUser')
            ->with(self::callback(static fn(UuidInterface $id): bool => $id->equals($user->id())));

        $mcpTokenRepository = $this->createMock(McpTokenRepository::class);
        $mcpTokenRepository->expects(self::once())->method('remove')
            ->with(self::callback(static fn(UuidInterface $id): bool => $id->equals($user->id())));

        $authorizationCodeRepository = $this->createMock(AuthorizationCodeRepository::class);
        $authorizationCodeRepository->expects(self::once())->method('deleteByUser')
            ->with(self::callback(static fn(UuidInterface $id): bool => $id->equals($user->id())));

        $oauthTokenRepository = $this->createMock(OAuthTokenRepository::class);
        $oauthTokenRepository->method('findActiveByUser')->willReturn([$token]);
        $oauthTokenRepository->expects(self::once())->method('save')->with($token);

        $result = (new DeleteUserCommandHandler(
            $userRepository,
            new GlobalAdminGuard($userRepository),
            $projectMemberRepository,
            $cardRepository,
            $cardViewRepository,
            $projectViewRepository,
            $mcpTokenRepository,
            $oauthTokenRepository,
            $authorizationCodeRepository,
        ))->__invoke(new DeleteUserCommand((string)$user->id(), (string)$actor->id()));

        self::assertSame($user, $result);
        self::assertTrue($user->isDeleted());
        self::assertNull($user->avatarStorageKey());
        self::assertNull($user->telegramLinkTokenHash());
        self::assertNull($user->telegramLinkTokenExpiresAt());
        self::assertFalse($card->assignees()->contains($user));
        self::assertNotNull($token->revokedAt());
    }

    public function testUnknownUserIsRejected(): void
    {
        $actor = $this->globalAdmin();

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => (string)$id === (string)$actor->id() ? $actor : null,
        );
        $userRepository->expects(self::never())->method('save');

        $this->expectException(UserNotFoundException::class);
        $this->handler($userRepository)->__invoke(
            new DeleteUserCommand((string)Uuid::uuid4(), (string)$actor->id()),
        );
    }

    public function testNonAdminActorIsRejected(): void
    {
        $actor = User::create(Uuid::uuid4(), 'user@example.com', 'hash', 'User');
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => match ((string)$id) {
                (string)$actor->id() => $actor,
                (string)$user->id() => $user,
                default => null,
            },
        );
        $userRepository->expects(self::never())->method('save');

        $this->expectException(AccessForbiddenException::class);
        $this->handler($userRepository)->__invoke(
            new DeleteUserCommand((string)$user->id(), (string)$actor->id()),
        );
    }

    public function testSelfDeletionIsRejected(): void
    {
        $actor = $this->globalAdmin();

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturn($actor);
        $userRepository->expects(self::never())->method('save');

        $this->expectException(AccessForbiddenException::class);
        $this->handler($userRepository)->__invoke(
            new DeleteUserCommand((string)$actor->id(), (string)$actor->id()),
        );
    }

    public function testDeletingGlobalAdminIsRejected(): void
    {
        $actor = $this->globalAdmin();
        $user = $this->globalAdmin();

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => match ((string)$id) {
                (string)$actor->id() => $actor,
                (string)$user->id() => $user,
                default => null,
            },
        );
        $userRepository->expects(self::never())->method('save');

        $this->expectException(AccessForbiddenException::class);
        $this->handler($userRepository)->__invoke(
            new DeleteUserCommand((string)$user->id(), (string)$actor->id()),
        );
    }

    public function testAdminDeletesPlainUser(): void
    {
        $actor = $this->admin();
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => match ((string)$id) {
                (string)$actor->id() => $actor,
                (string)$user->id() => $user,
                default => null,
            },
        );
        $userRepository->expects(self::once())->method('save')->with($user);

        $result = $this->handler($userRepository)->__invoke(
            new DeleteUserCommand((string)$user->id(), (string)$actor->id()),
        );

        self::assertSame($user, $result);
        self::assertTrue($result->isDeleted());
    }

    public function testAdminDeletesModerator(): void
    {
        $actor = $this->admin();
        $user = User::create(Uuid::uuid4(), 'mod@example.com', 'hash', 'Mod');
        $user->assignRole(UserRole::ROLE_MODERATOR);

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => match ((string)$id) {
                (string)$actor->id() => $actor,
                (string)$user->id() => $user,
                default => null,
            },
        );
        $userRepository->expects(self::once())->method('save')->with($user);

        $this->handler($userRepository)->__invoke(
            new DeleteUserCommand((string)$user->id(), (string)$actor->id()),
        );

        self::assertTrue($user->isDeleted());
    }

    public function testAdminCannotDeleteAdminTarget(): void
    {
        $actor = $this->admin();
        $user = $this->admin();

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => match ((string)$id) {
                (string)$actor->id() => $actor,
                (string)$user->id() => $user,
                default => null,
            },
        );
        $userRepository->expects(self::never())->method('save');

        $this->expectException(AccessForbiddenException::class);
        $this->handler($userRepository)->__invoke(
            new DeleteUserCommand((string)$user->id(), (string)$actor->id()),
        );
    }

    public function testAdminCannotDeleteGlobalAdminTarget(): void
    {
        $actor = $this->admin();
        $user = $this->globalAdmin();

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => match ((string)$id) {
                (string)$actor->id() => $actor,
                (string)$user->id() => $user,
                default => null,
            },
        );
        $userRepository->expects(self::never())->method('save');

        $this->expectException(AccessForbiddenException::class);
        $this->handler($userRepository)->__invoke(
            new DeleteUserCommand((string)$user->id(), (string)$actor->id()),
        );
    }

    public function testGlobalAdminDeletesAdminTarget(): void
    {
        $actor = $this->globalAdmin();
        $user = $this->admin();

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => match ((string)$id) {
                (string)$actor->id() => $actor,
                (string)$user->id() => $user,
                default => null,
            },
        );
        $userRepository->expects(self::once())->method('save')->with($user);

        $this->handler($userRepository)->__invoke(
            new DeleteUserCommand((string)$user->id(), (string)$actor->id()),
        );

        self::assertTrue($user->isDeleted());
    }

    private function handler(UserRepository $userRepository): DeleteUserCommandHandler
    {
        return new DeleteUserCommandHandler(
            $userRepository,
            new GlobalAdminGuard($userRepository),
            $this->createMock(ProjectMemberRepository::class),
            $this->createMock(CardRepository::class),
            $this->createMock(CardViewRepository::class),
            $this->createMock(ProjectViewRepository::class),
            $this->createMock(McpTokenRepository::class),
            $this->createMock(OAuthTokenRepository::class),
            $this->createMock(AuthorizationCodeRepository::class),
        );
    }

    private function globalAdmin(): User
    {
        $user = User::create(Uuid::uuid4(), 'admin@example.com', 'hash', 'Admin');
        $user->promoteToGlobalAdmin();

        return $user;
    }

    private function admin(): User
    {
        $user = User::create(Uuid::uuid4(), 'admin@example.com', 'hash', 'Admin');
        $user->assignRole(UserRole::ROLE_ADMIN);

        return $user;
    }
}
