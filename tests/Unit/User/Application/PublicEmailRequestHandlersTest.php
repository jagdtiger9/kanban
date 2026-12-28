<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application;

use App\User\Application\Message\Command\ForgotPasswordCommand;
use App\User\Application\Message\Command\ResendConfirmationCommand;
use App\User\Application\MessageHandler\ForgotPasswordCommandHandler;
use App\User\Application\MessageHandler\ResendConfirmationCommandHandler;
use App\User\Application\Service\CaptchaVerifier;
use App\User\Application\Service\PublicRequestLimiter;
use App\User\Application\Service\RegistrationMailer;
use App\User\Domain\Entity\RegistrationSettings;
use App\User\Domain\Entity\User;
use App\User\Domain\Exception\CaptchaFailedException;
use App\User\Domain\Exception\TooManyRequestsException;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\ValueObject\EmailTemplate;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

/** Resend confirmation and forgot password: same guards, silent on unknown emails. */
final class PublicEmailRequestHandlersTest extends TestCase
{
    private UserRepository&MockObject $repo;
    private PublicRequestLimiter&MockObject $limiter;
    private CaptchaVerifier&MockObject $captcha;
    private RegistrationMailer&MockObject $mailer;

    protected function setUp(): void
    {
        $this->repo = $this->createMock(UserRepository::class);
        $this->limiter = $this->createMock(PublicRequestLimiter::class);
        $this->captcha = $this->createMock(CaptchaVerifier::class);
        $this->mailer = $this->createMock(RegistrationMailer::class);
    }

    public function testResendSendsANewConfirmationLetterToUnconfirmedUser(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $this->captcha->expects(self::once())->method('verify')->with('t', 'resend_confirmation');
        $this->repo->expects(self::once())->method('findByEmail')->with('alice@example.com')->willReturn($user);
        $this->repo->expects(self::once())->method('save')->with($user);
        $this->mailer->expects(self::once())
            ->method('send')
            ->with(self::anything(), 'alice@example.com', self::stringStartsWith('https://kanban.test/confirm/'), 24);

        $this->resend()(new ResendConfirmationCommand(' Alice@Example.com ', 't'));

        self::assertNotNull($user->confirmationTokenHash());
    }

    public function testResendIsSilentForUnknownAndConfirmedEmails(): void
    {
        $confirmed = User::create(Uuid::uuid4(), 'bob@example.com', 'hash', 'Bob');
        $confirmed->confirmAccount();
        $this->repo->method('findByEmail')->willReturnOnConsecutiveCalls(null, $confirmed);
        $this->repo->expects(self::never())->method('save');
        $this->mailer->expects(self::never())->method('send');

        $this->resend()(new ResendConfirmationCommand('nobody@example.com'));
        $this->resend()(new ResendConfirmationCommand('bob@example.com'));
    }

    public function testResendIsRateLimited(): void
    {
        $this->limiter->expects(self::once())
            ->method('consume')
            ->with('resend_confirmation', RegistrationSettings::DEFAULT_REQUESTS_PER_HOUR)
            ->willThrowException(new TooManyRequestsException('slow down'));
        $this->repo->expects(self::never())->method('findByEmail');

        $this->expectException(TooManyRequestsException::class);
        $this->resend()(new ResendConfirmationCommand('alice@example.com'));
    }

    public function testForgotPasswordSendsResetLetterToKnownUser(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->confirmAccount();
        $this->captcha->expects(self::once())->method('verify')->with('t', 'forgot_password');
        $this->repo->method('findByEmail')->willReturn($user);
        $this->repo->expects(self::once())->method('save')->with($user);
        $sentLink = null;
        $this->mailer->expects(self::once())
            ->method('send')
            ->willReturnCallback(function (EmailTemplate $template, string $to, string $link, int $hours) use (&$sentLink): void {
                self::assertSame('default reset', $template->subject);
                self::assertSame('alice@example.com', $to);
                self::assertSame(24, $hours);
                $sentLink = $link;
            });

        $this->forgot()(new ForgotPasswordCommand('alice@example.com', 't'));

        self::assertIsString($sentLink);
        self::assertMatchesRegularExpression('#^https://kanban\.test/reset-password/[0-9a-f]{64}$#', $sentLink);
        self::assertSame(hash('sha256', substr($sentLink, -64)), $user->passwordResetTokenHash());
    }

    public function testForgotPasswordIsSilentForUnknownAndDeletedEmails(): void
    {
        $deleted = User::create(Uuid::uuid4(), 'bob@example.com', 'hash', 'Bob');
        $deleted->delete();
        $this->repo->method('findByEmail')->willReturnOnConsecutiveCalls(null, $deleted);
        $this->repo->expects(self::never())->method('save');
        $this->mailer->expects(self::never())->method('send');

        $this->forgot()(new ForgotPasswordCommand('nobody@example.com'));
        $this->forgot()(new ForgotPasswordCommand('bob@example.com'));
    }

    public function testForgotPasswordNeedsTheCaptcha(): void
    {
        $this->captcha->method('verify')->willThrowException(new CaptchaFailedException('bot'));
        $this->repo->expects(self::never())->method('findByEmail');

        $this->expectException(CaptchaFailedException::class);
        $this->forgot()(new ForgotPasswordCommand('alice@example.com'));
    }

    private function resend(): ResendConfirmationCommandHandler
    {
        return new ResendConfirmationCommandHandler(
            $this->repo,
            RegistrationTestDoubles::settingsRepository(RegistrationSettings::createDefault()),
            $this->limiter,
            $this->captcha,
            RegistrationTestDoubles::letters($this->mailer),
        );
    }

    private function forgot(): ForgotPasswordCommandHandler
    {
        return new ForgotPasswordCommandHandler(
            $this->repo,
            RegistrationTestDoubles::settingsRepository(RegistrationSettings::createDefault()),
            $this->limiter,
            $this->captcha,
            RegistrationTestDoubles::letters($this->mailer),
        );
    }
}
