<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application;

use App\User\Application\MessageHandler\SendPasswordResetEmailHandler;
use App\User\Application\Service\RegistrationMailer;
use App\User\Domain\Entity\RegistrationSettings;
use App\User\Domain\Entity\User;
use App\User\Domain\Event\UserPasswordResetRequested;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\ValueObject\EmailTemplate;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class SendPasswordResetEmailHandlerTest extends TestCase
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

    public function testIssuesResetTokenForTheConfiguredLifetimeAndSendsTheLetter(): void
    {
        $this->settings->update(5, 48, 50);
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $this->repo->method('findById')->willReturn($user);
        $this->repo->expects(self::once())->method('save')->with($user);

        $sentLink = null;
        $this->mailer->expects(self::once())
            ->method('send')
            ->willReturnCallback(function (EmailTemplate $template, string $to, string $link, int $hours) use (&$sentLink): void {
                self::assertSame('default reset', $template->subject);
                self::assertSame('alice@example.com', $to);
                self::assertSame(48, $hours);
                $sentLink = $link;
            });

        $before = new \DateTimeImmutable('+48 hours');
        $this->handler()->onUserPasswordResetRequested(new UserPasswordResetRequested($user->id()->toString()));
        $after = new \DateTimeImmutable('+48 hours');

        self::assertIsString($sentLink);
        self::assertMatchesRegularExpression('#^https://kanban\.test/reset-password/[0-9a-f]{64}$#', $sentLink);
        self::assertSame(hash('sha256', substr($sentLink, -64)), $user->passwordResetTokenHash());
        self::assertGreaterThanOrEqual($before, $user->passwordResetTokenExpiresAt());
        self::assertLessThanOrEqual($after, $user->passwordResetTokenExpiresAt());
    }

    public function testIgnoresMissingUser(): void
    {
        $this->repo->method('findById')->willReturn(null);
        $this->repo->expects(self::never())->method('save');
        $this->mailer->expects(self::never())->method('send');

        $this->handler()->onUserPasswordResetRequested(new UserPasswordResetRequested(Uuid::uuid4()->toString()));
    }

    public function testIgnoresDeletedUser(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->delete();
        $this->repo->method('findById')->willReturn($user);
        $this->repo->expects(self::never())->method('save');
        $this->mailer->expects(self::never())->method('send');

        $this->handler()->onUserPasswordResetRequested(new UserPasswordResetRequested($user->id()->toString()));

        self::assertNull($user->passwordResetTokenHash());
    }

    private function handler(): SendPasswordResetEmailHandler
    {
        return new SendPasswordResetEmailHandler($this->repo, RegistrationTestDoubles::letters($this->mailer, $this->settings));
    }
}
