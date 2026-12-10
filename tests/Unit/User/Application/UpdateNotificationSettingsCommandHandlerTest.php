<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application;

use App\User\Application\Message\Command\UpdateNotificationSettingsCommand;
use App\User\Application\MessageHandler\UpdateNotificationSettingsCommandHandler;
use App\User\Domain\Entity\User;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\ValueObject\DndMode;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class UpdateNotificationSettingsCommandHandlerTest extends TestCase
{
    private UserRepository $userRepository;

    protected function setUp(): void
    {
        $this->userRepository = $this->createMock(UserRepository::class);
    }

    private function handler(): UpdateNotificationSettingsCommandHandler
    {
        return new UpdateNotificationSettingsCommandHandler($this->userRepository);
    }

    public function testStoresTheSettingsAndSavesTheUser(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $this->userRepository->method('findById')->willReturn($user);
        $this->userRepository->expects($this->once())->method('save')->with($user);

        $result = $this->handler()->__invoke(
            new UpdateNotificationSettingsCommand(
                'Europe/Moscow',
                'window',
                '22:00',
                '08:00',
                (string)$user->id(),
            )
        );

        self::assertSame($user, $result);
        self::assertSame('Europe/Moscow', $result->timezone());
        self::assertSame(DndMode::Window, $result->dndMode());
        self::assertSame('22:00', $result->dndFrom());
        self::assertSame('08:00', $result->dndTo());
    }

    public function testClearsTheSettingsWhenNullIsGiven(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->changeNotificationSettings('Europe/Moscow', 'window', '22:00', '08:00');
        $this->userRepository->method('findById')->willReturn($user);
        $this->userRepository->expects($this->once())->method('save')->with($user);

        $result = $this->handler()->__invoke(
            new UpdateNotificationSettingsCommand(null, 'off', null, null, (string)$user->id())
        );

        self::assertSame($user, $result);
        self::assertNull($result->timezone());
        self::assertSame(DndMode::Off, $result->dndMode());
        self::assertNull($result->dndFrom());
        self::assertNull($result->dndTo());
    }

    public function testThrowsWhenUserIsMissing(): void
    {
        $this->userRepository->method('findById')->willReturn(null);
        $this->userRepository->expects($this->never())->method('save');
        $this->expectException(UserNotFoundException::class);

        $this->handler()->__invoke(
            new UpdateNotificationSettingsCommand(
                'Europe/Moscow',
                'off',
                null,
                null,
                (string)Uuid::uuid4(),
            )
        );
    }
}
