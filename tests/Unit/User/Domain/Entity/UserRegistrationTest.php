<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Domain\Entity;

use App\User\Domain\Entity\User;
use App\User\Domain\Event\UserEmailConfirmed;
use App\User\Domain\Exception\PasswordResetTokenExpiredException;
use App\User\Domain\Exception\PasswordResetTokenInvalidException;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class UserRegistrationTest extends TestCase
{
    public function testDisplayNameFromEmail(): void
    {
        self::assertSame('ivan_petrov_mail_ru', User::displayNameFromEmail(' Ivan.Petrov@Mail.RU '));
        self::assertSame(100, mb_strlen(User::displayNameFromEmail(str_repeat('a', 150) . '@x.io')));
    }

    public function testConfirmingByLinkRecordsTheWelcomeEvent(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->beginEmailConfirmation('token-hash', new \DateTimeImmutable('+1 hour'));

        $user->confirmWithToken('token-hash', new \DateTimeImmutable());

        $events = $user->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(UserEmailConfirmed::class, $events[0]);
        self::assertSame('alice@example.com', $events[0]->email);
    }

    public function testResetReplacesThePasswordAndBurnsTheToken(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'old', 'Alice');
        $user->confirmAccount();
        $user->beginPasswordReset('reset-hash', new \DateTimeImmutable('+1 hour'));

        $user->resetPasswordWithToken('reset-hash', 'new', new \DateTimeImmutable());

        self::assertSame('new', $user->passwordHash());
        self::assertNull($user->passwordResetTokenHash());
        self::assertNull($user->passwordResetTokenExpiresAt());
        self::assertSame([], $user->releaseEvents());
    }

    public function testChangingPasswordBurnsAnOutstandingResetToken(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'old', 'Alice');
        $user->beginPasswordReset('reset-hash', new \DateTimeImmutable('+1 hour'));

        $user->changePasswordHash('new');

        self::assertSame('new', $user->passwordHash());
        self::assertNull($user->passwordResetTokenHash());
        self::assertNull($user->passwordResetTokenExpiresAt());
        $this->expectException(PasswordResetTokenInvalidException::class);
        $user->resetPasswordWithToken('reset-hash', 'other', new \DateTimeImmutable());
    }

    public function testResetConfirmsAnUnconfirmedAccount(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'old', 'Alice');
        $user->beginEmailConfirmation('confirm-hash', new \DateTimeImmutable('+1 hour'));
        $user->beginPasswordReset('reset-hash', new \DateTimeImmutable('+1 hour'));
        $now = new \DateTimeImmutable();

        $user->resetPasswordWithToken('reset-hash', 'new', $now);

        self::assertTrue($user->isConfirmed());
        self::assertEquals($now, $user->confirmedAt());
        self::assertNull($user->confirmationTokenHash());
        $events = $user->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(UserEmailConfirmed::class, $events[0]);
        self::assertSame('alice@example.com', $events[0]->email);
    }

    public function testWrongTokenKeepsEverything(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'old', 'Alice');
        $user->beginPasswordReset('reset-hash', new \DateTimeImmutable('+1 hour'));

        try {
            $user->resetPasswordWithToken('other-hash', 'new', new \DateTimeImmutable());
            self::fail('Expected an invalid token');
        } catch (PasswordResetTokenInvalidException) {
        }

        self::assertSame('old', $user->passwordHash());
        self::assertSame('reset-hash', $user->passwordResetTokenHash());
    }

    public function testNoTokenIsInvalid(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'old', 'Alice');

        $this->expectException(PasswordResetTokenInvalidException::class);
        $user->resetPasswordWithToken('any', 'new', new \DateTimeImmutable());
    }

    public function testExpiredToken(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'old', 'Alice');
        $user->beginPasswordReset('reset-hash', new \DateTimeImmutable('-1 second'));

        $this->expectException(PasswordResetTokenExpiredException::class);
        $user->resetPasswordWithToken('reset-hash', 'new', new \DateTimeImmutable());
    }

    public function testEmptyResetTokenHashIsRejected(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'old', 'Alice');

        $this->expectException(\InvalidArgumentException::class);
        $user->beginPasswordReset('', new \DateTimeImmutable('+1 hour'));
    }
}
