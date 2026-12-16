<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application;

use App\Board\Application\Service\CardRemover;
use App\Board\Domain\Entity\Card;
use App\Board\Domain\Repository\AttachmentRepository;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\ColumnDailySettingRepository;
use App\Board\Domain\Repository\CommentRepository;
use App\News\Domain\Repository\NewsPostRepository;
use App\OAuth\Domain\Repository\OAuthTokenRepository;
use App\Shared\Domain\Exception\AccessForbiddenException;
use App\User\Application\Message\Command\PurgeUserCommand;
use App\User\Application\MessageHandler\PurgeUserCommandHandler;
use App\User\Application\Service\GlobalAdminGuard;
use App\User\Domain\Entity\User;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\ValueObject\UserRole;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class PurgeUserCommandHandlerTest extends TestCase
{
    public function testPurgesDeletedUserAndRemovesDraftCards(): void
    {
        $actor = $this->globalAdmin();
        $user = $this->deletedUser();

        $draft = Card::create(Uuid::uuid4(), Uuid::uuid4(), $user->id(), 'Draft', '', 0, null, true);

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => match ((string)$id) {
                (string)$actor->id() => $actor,
                (string)$user->id() => $user,
                default => null,
            },
        );
        $userRepository->expects(self::once())->method('remove')->with($user);

        $cardRepository = $this->createMock(CardRepository::class);
        $cardRepository->expects(self::once())->method('nullifyCreator')
            ->with(self::callback(static fn(UuidInterface $id): bool => $id->equals($user->id())));
        $cardRepository->method('findDraftsByCreator')->willReturn([$draft]);

        $commentRepository = $this->createMock(CommentRepository::class);
        $commentRepository->expects(self::once())->method('nullifyAuthor')
            ->with(self::callback(static fn(UuidInterface $id): bool => $id->equals($user->id())));
        $commentRepository->expects(self::once())->method('deleteByCards')
            ->with([$draft->id()]);

        $newsPostRepository = $this->createMock(NewsPostRepository::class);
        $newsPostRepository->expects(self::once())->method('nullifyAuthor')
            ->with(self::callback(static fn(UuidInterface $id): bool => $id->equals($user->id())));

        $attachmentRepository = $this->createMock(AttachmentRepository::class);
        $attachmentRepository->expects(self::once())->method('nullifyUploader')
            ->with(self::callback(static fn(UuidInterface $id): bool => $id->equals($user->id())));

        $columnDailySettingRepository = $this->createMock(ColumnDailySettingRepository::class);
        $columnDailySettingRepository->expects(self::once())->method('deleteByUser')
            ->with(self::callback(static fn(UuidInterface $id): bool => $id->equals($user->id())));

        $oauthTokenRepository = $this->createMock(OAuthTokenRepository::class);
        $oauthTokenRepository->expects(self::once())->method('deleteByUser')
            ->with(self::callback(static fn(UuidInterface $id): bool => $id->equals($user->id())));

        $removerCards = $this->createMock(CardRepository::class);
        $removerCards->expects(self::once())->method('remove')->with($draft);
        $removerAttachments = $this->createMock(AttachmentRepository::class);
        $removerAttachments->method('findByCard')->willReturn([]);

        $this->handler(
            $userRepository,
            $cardRepository,
            $commentRepository,
            $newsPostRepository,
            $attachmentRepository,
            $columnDailySettingRepository,
            $oauthTokenRepository,
            new CardRemover($removerCards, $removerAttachments),
        )->__invoke(new PurgeUserCommand((string)$user->id(), (string)$actor->id()));
    }

    public function testCliPathPurgesWithoutActor(): void
    {
        $user = $this->deletedUser();

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturn($user);
        $userRepository->expects(self::once())->method('remove')->with($user);

        $cardRepository = $this->createMock(CardRepository::class);
        $cardRepository->method('findDraftsByCreator')->willReturn([]);

        $this->handler(
            $userRepository,
            $cardRepository,
            $this->createMock(CommentRepository::class),
            $this->createMock(NewsPostRepository::class),
            $this->createMock(AttachmentRepository::class),
            $this->createMock(ColumnDailySettingRepository::class),
            $this->createMock(OAuthTokenRepository::class),
            new CardRemover($this->createMock(CardRepository::class), $this->createMock(AttachmentRepository::class)),
        )->__invoke(new PurgeUserCommand((string)$user->id(), null));
    }

    public function testUnknownUserIsRejected(): void
    {
        $actor = $this->globalAdmin();

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => (string)$id === (string)$actor->id() ? $actor : null,
        );
        $userRepository->expects(self::never())->method('remove');

        $this->expectException(UserNotFoundException::class);
        $this->handler($userRepository)->__invoke(
            new PurgeUserCommand((string)Uuid::uuid4(), (string)$actor->id()),
        );
    }

    public function testNonAdminActorIsRejected(): void
    {
        $actor = User::create(Uuid::uuid4(), 'user@example.com', 'hash', 'User');
        $user = $this->deletedUser();

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => match ((string)$id) {
                (string)$actor->id() => $actor,
                (string)$user->id() => $user,
                default => null,
            },
        );
        $userRepository->expects(self::never())->method('remove');

        $this->expectException(AccessForbiddenException::class);
        $this->handler($userRepository)->__invoke(
            new PurgeUserCommand((string)$user->id(), (string)$actor->id()),
        );
    }

    public function testSelfPurgeIsRejected(): void
    {
        $actor = $this->globalAdmin();

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturn($actor);
        $userRepository->expects(self::never())->method('remove');

        $this->expectException(AccessForbiddenException::class);
        $this->handler($userRepository)->__invoke(
            new PurgeUserCommand((string)$actor->id(), (string)$actor->id()),
        );
    }

    public function testNotDeletedUserIsRejected(): void
    {
        $actor = $this->globalAdmin();
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => match ((string)$id) {
                (string)$actor->id() => $actor,
                (string)$user->id() => $user,
                default => null,
            },
        );
        $userRepository->expects(self::never())->method('remove');

        $this->expectException(AccessForbiddenException::class);
        $this->handler($userRepository)->__invoke(
            new PurgeUserCommand((string)$user->id(), (string)$actor->id()),
        );
    }

    public function testGlobalAdminTargetIsRejected(): void
    {
        $actor = $this->globalAdmin();
        $user = $this->deletedUser();
        $user->promoteToGlobalAdmin();

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => match ((string)$id) {
                (string)$actor->id() => $actor,
                (string)$user->id() => $user,
                default => null,
            },
        );
        $userRepository->expects(self::never())->method('remove');

        $this->expectException(AccessForbiddenException::class);
        $this->handler($userRepository)->__invoke(
            new PurgeUserCommand((string)$user->id(), (string)$actor->id()),
        );
    }

    public function testAdminPurgesPlainUser(): void
    {
        $actor = $this->admin();
        $user = $this->deletedUser();

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => match ((string)$id) {
                (string)$actor->id() => $actor,
                (string)$user->id() => $user,
                default => null,
            },
        );
        $userRepository->expects(self::once())->method('remove')->with($user);

        $this->handler($userRepository)->__invoke(
            new PurgeUserCommand((string)$user->id(), (string)$actor->id()),
        );
    }

    public function testAdminPurgesModerator(): void
    {
        $actor = $this->admin();
        $user = $this->deletedUser();
        $user->assignRole(UserRole::ROLE_MODERATOR);

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => match ((string)$id) {
                (string)$actor->id() => $actor,
                (string)$user->id() => $user,
                default => null,
            },
        );
        $userRepository->expects(self::once())->method('remove')->with($user);

        $this->handler($userRepository)->__invoke(
            new PurgeUserCommand((string)$user->id(), (string)$actor->id()),
        );
    }

    public function testAdminCannotPurgeAdminTarget(): void
    {
        $actor = $this->admin();
        $user = $this->deletedUser();
        $user->assignRole(UserRole::ROLE_ADMIN);

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => match ((string)$id) {
                (string)$actor->id() => $actor,
                (string)$user->id() => $user,
                default => null,
            },
        );
        $userRepository->expects(self::never())->method('remove');

        $this->expectException(AccessForbiddenException::class);
        $this->handler($userRepository)->__invoke(
            new PurgeUserCommand((string)$user->id(), (string)$actor->id()),
        );
    }

    public function testAdminCannotPurgeGlobalAdminTarget(): void
    {
        $actor = $this->admin();
        $user = $this->deletedUser();
        $user->promoteToGlobalAdmin();

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => match ((string)$id) {
                (string)$actor->id() => $actor,
                (string)$user->id() => $user,
                default => null,
            },
        );
        $userRepository->expects(self::never())->method('remove');

        $this->expectException(AccessForbiddenException::class);
        $this->handler($userRepository)->__invoke(
            new PurgeUserCommand((string)$user->id(), (string)$actor->id()),
        );
    }

    public function testGlobalAdminPurgesAdminTarget(): void
    {
        $actor = $this->globalAdmin();
        $user = $this->deletedUser();
        $user->assignRole(UserRole::ROLE_ADMIN);

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?User => match ((string)$id) {
                (string)$actor->id() => $actor,
                (string)$user->id() => $user,
                default => null,
            },
        );
        $userRepository->expects(self::once())->method('remove')->with($user);

        $this->handler($userRepository)->__invoke(
            new PurgeUserCommand((string)$user->id(), (string)$actor->id()),
        );
    }

    /**
     * @param CardRepository|null $cardRepository
     */
    private function handler(
        UserRepository $userRepository,
        ?CardRepository $cardRepository = null,
        ?CommentRepository $commentRepository = null,
        ?NewsPostRepository $newsPostRepository = null,
        ?AttachmentRepository $attachmentRepository = null,
        ?ColumnDailySettingRepository $columnDailySettingRepository = null,
        ?OAuthTokenRepository $oauthTokenRepository = null,
        ?CardRemover $cardRemover = null,
    ): PurgeUserCommandHandler {
        $cardRemoverParam = $cardRemover ?? new CardRemover(
            $this->createMock(CardRepository::class),
            $this->createMock(AttachmentRepository::class),
        );
        return new PurgeUserCommandHandler(
            $userRepository,
            new GlobalAdminGuard($userRepository),
            $cardRepository ?? $this->createMock(CardRepository::class),
            $commentRepository ?? $this->createMock(CommentRepository::class),
            $newsPostRepository ?? $this->createMock(NewsPostRepository::class),
            $attachmentRepository ?? $this->createMock(AttachmentRepository::class),
            $columnDailySettingRepository ?? $this->createMock(ColumnDailySettingRepository::class),
            $oauthTokenRepository ?? $this->createMock(OAuthTokenRepository::class),
            $cardRemoverParam,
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

    private function deletedUser(): User
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->delete();

        return $user;
    }
}
