<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application;

use App\User\Application\Message\Command\ChangeDisplayNameCommand;
use App\User\Application\MessageHandler\ChangeDisplayNameCommandHandler;
use App\User\Domain\Entity\User;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\Repository\UserRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class ChangeDisplayNameCommandHandlerTest extends TestCase
{
    private UserRepository $userRepository;

    protected function setUp(): void
    {
        $this->userRepository = $this->createMock(UserRepository::class);
    }

    private function handler(): ChangeDisplayNameCommandHandler
    {
        return new ChangeDisplayNameCommandHandler($this->userRepository);
    }

    public function testChangesTheNameAndSavesTheUser(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $this->userRepository->method('findById')->willReturn($user);
        $this->userRepository->expects($this->once())->method('save')->with($user);

        $result = $this->handler()->__invoke(
            new ChangeDisplayNameCommand('  Alice Smith  ', (string)$user->id())
        );

        self::assertSame($user, $result);
        self::assertSame('Alice Smith', $result->displayName());
    }

    public function testRejectsABlankName(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $this->userRepository->method('findById')->willReturn($user);
        $this->userRepository->expects($this->never())->method('save');
        $this->expectException(\InvalidArgumentException::class);

        $this->handler()->__invoke(
            new ChangeDisplayNameCommand('   ', (string)$user->id())
        );
    }

    public function testThrowsWhenUserIsMissing(): void
    {
        $this->userRepository->method('findById')->willReturn(null);
        $this->userRepository->expects($this->never())->method('save');
        $this->expectException(UserNotFoundException::class);

        $this->handler()->__invoke(
            new ChangeDisplayNameCommand('Alice', (string)Uuid::uuid4())
        );
    }
}
