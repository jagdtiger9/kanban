<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application;

use App\User\Application\Message\Command\UpdatePreferencesCommand;
use App\User\Application\MessageHandler\UpdatePreferencesCommandHandler;
use App\User\Domain\Entity\User;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\Repository\UserRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class UpdatePreferencesCommandHandlerTest extends TestCase
{
    private UserRepository $userRepository;

    protected function setUp(): void
    {
        $this->userRepository = $this->createMock(UserRepository::class);
    }

    private function handler(): UpdatePreferencesCommandHandler
    {
        return new UpdatePreferencesCommandHandler($this->userRepository);
    }

    public function testStoresPreferencesAndSavesTheUser(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $this->userRepository->method('findById')->willReturn($user);
        $this->userRepository->expects($this->once())->method('save')->with($user);

        $result = $this->handler()->__invoke(
            new UpdatePreferencesCommand(true, (string)$user->id())
        );

        self::assertSame($user, $result);
        self::assertTrue($result->preferences()->notificationsKeepOpen);
    }

    public function testThrowsWhenUserIsMissing(): void
    {
        $this->userRepository->method('findById')->willReturn(null);
        $this->userRepository->expects($this->never())->method('save');
        $this->expectException(UserNotFoundException::class);

        $this->handler()->__invoke(
            new UpdatePreferencesCommand(true, (string)Uuid::uuid4())
        );
    }
}
