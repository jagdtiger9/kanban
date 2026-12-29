<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application;

use Aljerom\SymfonyBoilerplate\DomainEvents\EventRepositoryInterface;
use App\User\Application\Message\Command\RegisterCommand;
use App\User\Application\MessageHandler\RegisterCommandHandler;
use App\User\Application\Service\CaptchaVerifier;
use App\User\Application\Service\PublicRequestLimiter;
use App\User\Domain\Entity\RegistrationSettings;
use App\User\Domain\Entity\User;
use App\User\Domain\Event\UserConfirmationRequested;
use App\User\Domain\Event\UserRegistered;
use App\User\Domain\Exception\CaptchaFailedException;
use App\User\Domain\Exception\TooManyRequestsException;
use App\User\Domain\Exception\UserAlreadyRegisteredException;
use App\User\Domain\Repository\RegistrationSettingsRepository;
use App\User\Domain\Repository\UserRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

final class RegisterCommandHandlerTest extends TestCase
{
    private UserRepository&MockObject $repo;
    private PasswordHasherFactoryInterface&MockObject $hasherFactory;
    private PublicRequestLimiter&MockObject $limiter;
    private CaptchaVerifier&MockObject $captcha;
    private EventRepositoryInterface&MockObject $events;

    protected function setUp(): void
    {
        $this->repo = $this->createMock(UserRepository::class);
        $this->hasherFactory = $this->createMock(PasswordHasherFactoryInterface::class);
        $this->limiter = $this->createMock(PublicRequestLimiter::class);
        $this->captcha = $this->createMock(CaptchaVerifier::class);
        $this->events = $this->createMock(EventRepositoryInterface::class);
    }

    public function testRateLimitStopsBeforeCaptchaAndLookup(): void
    {
        $this->limiter->expects(self::once())
            ->method('consume')
            ->with(RegistrationSettings::DEFAULT_REQUESTS_PER_HOUR)
            ->willThrowException(new TooManyRequestsException('slow down'));
        $this->captcha->expects(self::never())->method('verify');
        $this->repo->expects(self::never())->method('findByEmail');

        $this->expectException(TooManyRequestsException::class);
        $this->handler()(new RegisterCommand('alice@example.com', 'secret123', 'token'));
    }

    public function testFailedCaptchaRegistersNothing(): void
    {
        $this->captcha->expects(self::once())
            ->method('verify')
            ->with('bad-token', 'register')
            ->willThrowException(new CaptchaFailedException('bot'));
        $this->repo->expects(self::never())->method('save');

        $this->expectException(CaptchaFailedException::class);
        $this->handler()(new RegisterCommand('alice@example.com', 'secret123', 'bad-token'));
    }

    public function testConfirmedEmailIsAlreadyRegistered(): void
    {
        $existing = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $existing->confirmAccount();
        $this->repo->expects(self::once())->method('findByEmail')->with('alice@example.com')->willReturn($existing);
        $this->repo->expects(self::never())->method('save');
        $this->events->expects(self::never())->method('append');

        $this->expectException(UserAlreadyRegisteredException::class);
        $this->handler()(new RegisterCommand(' ALICE@Example.COM ', 'secret123'));
    }

    public function testUnconfirmedEmailRequestsTheLetterAgainAndKeepsItsPassword(): void
    {
        $existing = User::create(Uuid::uuid4(), 'alice@example.com', 'old-hash', 'Alice');
        $this->repo->method('findByEmail')->willReturn($existing);
        $this->repo->expects(self::never())->method('save');
        $this->hasherFactory->expects(self::never())->method('getPasswordHasher');

        $requested = null;
        $this->events->expects(self::once())
            ->method('append')
            ->willReturnCallback(function (UserConfirmationRequested $event) use (&$requested): void {
                $requested = $event;
            });

        $result = $this->handler()(new RegisterCommand('alice@example.com', 'new-secret'));

        self::assertSame($existing, $result);
        self::assertSame('old-hash', $result->passwordHash());
        self::assertNull($result->confirmationTokenHash());
        self::assertNotNull($requested);
        self::assertSame($existing->id()->toString(), $requested->userId);
    }

    public function testRegistersUnconfirmedUserNamedAfterTheEmail(): void
    {
        $hasher = $this->createMock(PasswordHasherInterface::class);
        $this->repo->expects(self::once())->method('findByEmail')->with('ivan.petrov@mail.ru')->willReturn(null);
        $this->hasherFactory->expects(self::once())->method('getPasswordHasher')->with(User::class)->willReturn($hasher);
        $hasher->expects(self::once())->method('hash')->with('secret123')->willReturn('hashed-secret123');

        $saved = null;
        $this->repo->expects(self::once())
            ->method('save')
            ->willReturnCallback(function (User $user) use (&$saved): void {
                $saved = $user;
            });

        $result = $this->handler()(new RegisterCommand(' Ivan.Petrov@Mail.ru ', 'secret123', 'token'));

        self::assertSame($saved, $result);
        self::assertSame('ivan.petrov@mail.ru', $result->email());
        self::assertSame('ivan_petrov_mail_ru', $result->displayName());
        self::assertSame('hashed-secret123', $result->passwordHash());
        self::assertFalse($result->isConfirmed());

        $events = $result->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(UserRegistered::class, $events[0]);
        self::assertSame('ivan.petrov@mail.ru', $events[0]->email);
    }

    private function handler(): RegisterCommandHandler
    {
        $settings = $this->createStub(RegistrationSettingsRepository::class);
        $settings->method('get')->willReturn(RegistrationSettings::createDefault());

        return new RegisterCommandHandler(
            $this->repo,
            $settings,
            $this->hasherFactory,
            $this->limiter,
            $this->captcha,
            $this->events,
        );
    }
}
