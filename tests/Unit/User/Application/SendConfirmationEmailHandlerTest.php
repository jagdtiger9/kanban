<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application;

use App\User\Application\MessageHandler\SendConfirmationEmailHandler;
use App\User\Application\Service\RegistrationMailer;
use App\User\Domain\Entity\RegistrationSettings;
use App\User\Domain\Entity\User;
use App\User\Domain\Event\UserConfirmationRequested;
use App\User\Domain\Event\UserRegistered;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\ValueObject\EmailTemplate;
use App\User\Domain\ValueObject\EmailTemplateKind;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class SendConfirmationEmailHandlerTest extends TestCase
{
    private UserRepository&MockObject $repo;
    private RegistrationMailer&MockObject $mailer;
    private RegistrationSettings $settings;

    protected function setUp(): void
    {
        $this->repo = $this->createMock(UserRepository::class);
        $this->mailer = $this->createMock(RegistrationMailer::class);
        $this->settings = RegistrationSettings::createDefault();
    }

    public function testIssuesTokenForTheConfiguredLifetimeAndSendsTheLetter(): void
    {
        $this->settings->update(5, 48, 50);
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $this->repo->method('findById')->willReturn($user);
        $this->repo->expects(self::once())->method('save')->with($user);

        $sentLink = null;
        $this->mailer->expects(self::once())
            ->method('send')
            ->willReturnCallback(function (EmailTemplate $template, string $to, string $link, int $hours) use (&$sentLink): void {
                self::assertSame('default confirmation', $template->subject);
                self::assertSame('alice@example.com', $to);
                self::assertSame(48, $hours);
                $sentLink = $link;
            });

        $before = new \DateTimeImmutable('+48 hours');
        $this->handler()->onUserRegistered(new UserRegistered($user->id()->toString(), 'alice@example.com', 'Alice'));
        $after = new \DateTimeImmutable('+48 hours');

        self::assertIsString($sentLink);
        self::assertMatchesRegularExpression('#^https://kanban\.test/confirm/[0-9a-f]{64}$#', $sentLink);
        self::assertSame(hash('sha256', substr($sentLink, -64)), $user->confirmationTokenHash());
        self::assertGreaterThanOrEqual($before, $user->confirmationTokenExpiresAt());
        self::assertLessThanOrEqual($after, $user->confirmationTokenExpiresAt());
    }

    public function testUsesTheAdminTemplate(): void
    {
        $this->settings->setEmailTemplate(EmailTemplateKind::Confirmation, new EmailTemplate('custom', 'Open {link}', '<a href="{link}">open</a>'));
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $this->repo->method('findById')->willReturn($user);
        $this->mailer->expects(self::once())
            ->method('send')
            ->with(self::callback(static fn(EmailTemplate $template): bool => $template->subject === 'custom'));

        $this->handler()->onUserRegistered(new UserRegistered($user->id()->toString(), 'alice@example.com', 'Alice'));
    }

    public function testIgnoresMissingUser(): void
    {
        $this->repo->method('findById')->willReturn(null);
        $this->repo->expects(self::never())->method('save');
        $this->mailer->expects(self::never())->method('send');

        $this->handler()->onUserRegistered(new UserRegistered(Uuid::uuid4()->toString(), 'alice@example.com', 'Alice'));
    }

    public function testIgnoresAlreadyConfirmedUser(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->confirmAccount();
        $this->repo->method('findById')->willReturn($user);
        $this->repo->expects(self::never())->method('save');
        $this->mailer->expects(self::never())->method('send');

        $this->handler()->onUserRegistered(new UserRegistered($user->id()->toString(), 'alice@example.com', 'Alice'));

        self::assertNull($user->confirmationTokenHash());
    }

    public function testConfirmationRequestSendsTheLetterAndSavesTheNewToken(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $this->repo->method('findById')->willReturn($user);
        $this->repo->expects(self::once())->method('save')->with($user);

        $sentLink = null;
        $this->mailer->expects(self::once())
            ->method('send')
            ->willReturnCallback(function (EmailTemplate $template, string $to, string $link) use (&$sentLink): void {
                self::assertSame('default confirmation', $template->subject);
                $sentLink = $link;
            });

        $this->handler()->onUserConfirmationRequested(new UserConfirmationRequested($user->id()->toString()));

        self::assertIsString($sentLink);
        self::assertSame(hash('sha256', substr($sentLink, -64)), $user->confirmationTokenHash());
    }

    public function testConfirmationRequestIgnoresDeletedUser(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->delete();
        $this->repo->method('findById')->willReturn($user);
        $this->repo->expects(self::never())->method('save');
        $this->mailer->expects(self::never())->method('send');

        $this->handler()->onUserConfirmationRequested(new UserConfirmationRequested($user->id()->toString()));

        self::assertNull($user->confirmationTokenHash());
    }

    private function handler(): SendConfirmationEmailHandler
    {
        return new SendConfirmationEmailHandler($this->repo, RegistrationTestDoubles::letters($this->mailer, $this->settings));
    }
}
