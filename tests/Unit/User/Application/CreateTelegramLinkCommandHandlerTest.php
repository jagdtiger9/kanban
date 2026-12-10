<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application;

use App\User\Application\Message\Command\CreateTelegramLinkCommand;
use App\User\Application\MessageHandler\CreateTelegramLinkCommandHandler;
use App\User\Domain\Entity\User;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\Repository\UserRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class CreateTelegramLinkCommandHandlerTest extends TestCase
{
    private UserRepository $userRepository;

    protected function setUp(): void
    {
        $this->userRepository = $this->createMock(UserRepository::class);
    }

    private function handler(string $botUsername): CreateTelegramLinkCommandHandler
    {
        return new CreateTelegramLinkCommandHandler($this->userRepository, $botUsername);
    }

    public function testStoresHashedTokenAndReturnsDeepLink(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $this->userRepository->method('findById')->willReturn($user);
        $this->userRepository->expects($this->once())->method('save')->with($user);

        $result = $this->handler('my_kanban_bot')->__invoke(
            new CreateTelegramLinkCommand((string)$user->id())
        );

        self::assertNotNull($result->link);
        $prefix = 'https://t.me/my_kanban_bot?start=';
        self::assertStringStartsWith($prefix, $result->link);
        $token = substr($result->link, strlen($prefix));

        self::assertNotSame($token, $user->telegramLinkTokenHash());
        self::assertSame(hash('sha256', $token), $user->telegramLinkTokenHash());
        self::assertNotNull($result->expiresAt);
        self::assertGreaterThan(new \DateTimeImmutable('+23 hours'), $result->expiresAt);
        self::assertSame($result->expiresAt, $user->telegramLinkTokenExpiresAt());
    }

    public function testReturnsNotConfiguredAndSavesNothingWhenBotUsernameIsEmpty(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $this->userRepository->method('findById')->willReturn($user);
        $this->userRepository->expects($this->never())->method('save');

        $result = $this->handler('')->__invoke(
            new CreateTelegramLinkCommand((string)$user->id())
        );

        self::assertNull($result->link);
        self::assertNull($result->expiresAt);
        self::assertNull($user->telegramLinkTokenHash());
    }

    public function testRegeneratesTheTokenOnEachCall(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $this->userRepository->method('findById')->willReturn($user);

        $first = $this->handler('my_kanban_bot')->__invoke(
            new CreateTelegramLinkCommand((string)$user->id())
        );
        $second = $this->handler('my_kanban_bot')->__invoke(
            new CreateTelegramLinkCommand((string)$user->id())
        );

        self::assertNotSame($first->link, $second->link);
    }

    public function testThrowsWhenUserIsMissing(): void
    {
        $this->userRepository->method('findById')->willReturn(null);
        $this->userRepository->expects($this->never())->method('save');
        $this->expectException(UserNotFoundException::class);

        $this->handler('my_kanban_bot')->__invoke(
            new CreateTelegramLinkCommand((string)Uuid::uuid4())
        );
    }
}
