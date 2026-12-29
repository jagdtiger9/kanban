<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application;

use App\User\Application\Message\Command\ResetPasswordWithTokenCommand;
use App\User\Application\MessageHandler\ResetPasswordWithTokenCommandHandler;
use App\User\Domain\Entity\User;
use App\User\Domain\Event\UserEmailConfirmed;
use App\User\Domain\Exception\PasswordResetTokenInvalidException;
use App\User\Domain\Repository\UserRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

final class PasswordResetFlowTest extends TestCase
{
    public function testResetStoresTheNewPasswordAndBurnsTheToken(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'old-hash', 'Alice');
        $user->beginPasswordReset(hash('sha256', 'raw-token'), new \DateTimeImmutable('+1 hour'));

        $repo = $this->createMock(UserRepository::class);
        $repo->expects(self::once())->method('findByPasswordResetTokenHash')->with(hash('sha256', 'raw-token'))->willReturn($user);
        $repo->expects(self::once())->method('save')->with($user);

        $this->handler($repo)(new ResetPasswordWithTokenCommand(' raw-token ', 'new-secret'));

        self::assertSame('hashed-new-secret', $user->passwordHash());
        self::assertNull($user->passwordResetTokenHash());
    }

    public function testResetOfAnUnconfirmedAccountRecordsEmailConfirmed(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'old-hash', 'Alice');
        $user->beginPasswordReset(hash('sha256', 'raw-token'), new \DateTimeImmutable('+1 hour'));

        $repo = $this->createMock(UserRepository::class);
        $repo->method('findByPasswordResetTokenHash')->willReturn($user);
        $repo->expects(self::once())->method('save')->with($user);

        $this->handler($repo)(new ResetPasswordWithTokenCommand('raw-token', 'new-secret'));

        $events = $user->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(UserEmailConfirmed::class, $events[0]);
        self::assertSame('alice@example.com', $events[0]->email);
    }

    public function testUnknownTokenIsRejected(): void
    {
        $repo = $this->createMock(UserRepository::class);
        $repo->method('findByPasswordResetTokenHash')->willReturn(null);
        $repo->expects(self::never())->method('save');

        $this->expectException(PasswordResetTokenInvalidException::class);
        $this->handler($repo)(new ResetPasswordWithTokenCommand('nope', 'new-secret'));
    }

    private function handler(UserRepository $repo): ResetPasswordWithTokenCommandHandler
    {
        $hasher = $this->createStub(PasswordHasherInterface::class);
        $hasher->method('hash')->willReturnCallback(static fn(string $plain): string => 'hashed-' . $plain);
        $factory = $this->createStub(PasswordHasherFactoryInterface::class);
        $factory->method('getPasswordHasher')->willReturn($hasher);

        return new ResetPasswordWithTokenCommandHandler($repo, $factory);
    }
}
