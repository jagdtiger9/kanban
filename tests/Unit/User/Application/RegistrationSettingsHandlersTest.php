<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application;

use App\Shared\Domain\Exception\AccessForbiddenException;
use App\User\Application\Message\Command\ResetEmailTemplateCommand;
use App\User\Application\Message\Command\SendTestEmailCommand;
use App\User\Application\Message\Command\UpdateEmailTemplateCommand;
use App\User\Application\Message\Command\UpdateRegistrationSettingsCommand;
use App\User\Application\Message\Query\GetRegistrationSettingsQuery;
use App\User\Application\MessageHandler\GetRegistrationSettingsQueryHandler;
use App\User\Application\MessageHandler\ResetEmailTemplateCommandHandler;
use App\User\Application\MessageHandler\SendTestEmailCommandHandler;
use App\User\Application\MessageHandler\UpdateEmailTemplateCommandHandler;
use App\User\Application\MessageHandler\UpdateRegistrationSettingsCommandHandler;
use App\User\Application\Service\GlobalAdminGuard;
use App\User\Application\Service\RegistrationMailer;
use App\User\Domain\Entity\RegistrationSettings;
use App\User\Domain\Entity\User;
use App\User\Domain\Repository\RegistrationSettingsRepository;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\ValueObject\EmailTemplate;
use App\User\Domain\ValueObject\EmailTemplateKind;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class RegistrationSettingsHandlersTest extends TestCase
{
    private User $admin;
    private User $member;
    private RegistrationSettings $settings;
    private RegistrationSettingsRepository $repo;

    protected function setUp(): void
    {
        $this->admin = User::create(Uuid::uuid4(), 'root@example.com', 'hash', 'Root');
        $this->admin->promoteToGlobalAdmin();
        $this->member = User::create(Uuid::uuid4(), 'bob@example.com', 'hash', 'Bob');
        $this->settings = RegistrationSettings::createDefault();
        $this->repo = RegistrationTestDoubles::settingsRepository($this->settings);
    }

    public function testShowsDefaultsWithEffectiveTemplates(): void
    {
        $this->settings->setEmailTemplate(EmailTemplateKind::Welcome, new EmailTemplate('Hi', 'Hi', '<p>Hi</p>'));

        $view = (new GetRegistrationSettingsQueryHandler($this->repo, RegistrationTestDoubles::resolver(), $this->guard()))(
            new GetRegistrationSettingsQuery($this->admin->id()->toString()),
        );

        self::assertSame(5, $view['requestsPerHour']);
        self::assertSame(24, $view['linkTtlHours']);
        self::assertSame(25, $view['unconfirmedTtlHours']);
        self::assertSame('default confirmation', $view['emailTemplates']['confirmation']['subject']);
        self::assertTrue($view['emailTemplates']['confirmation']['isDefault']);
        self::assertSame('Hi', $view['emailTemplates']['welcome']['subject']);
        self::assertFalse($view['emailTemplates']['welcome']['isDefault']);
        self::assertSame(
            ['subject' => 'default welcome', 'markdown' => 'Go {link}'],
            $view['emailTemplates']['welcome']['builtIn'],
        );
    }

    public function testOnlyGlobalAdminSeesTheSettings(): void
    {
        $this->expectException(AccessForbiddenException::class);
        (new GetRegistrationSettingsQueryHandler($this->repo, RegistrationTestDoubles::resolver(), $this->guard()))(
            new GetRegistrationSettingsQuery($this->member->id()->toString()),
        );
    }

    public function testUpdatesNumbers(): void
    {
        (new UpdateRegistrationSettingsCommandHandler($this->repo, $this->guard()))(
            new UpdateRegistrationSettingsCommand(10, 12, 30, $this->admin->id()->toString()),
        );

        self::assertSame(10, $this->settings->requestsPerHour());
        self::assertSame(12, $this->settings->linkTtlHours());
        self::assertSame(30, $this->settings->unconfirmedTtlHours());
        self::assertSame($this->settings, $this->repo->saved);
    }

    public function testSavesAndResetsATemplate(): void
    {
        (new UpdateEmailTemplateCommandHandler($this->repo, $this->guard()))(
            new UpdateEmailTemplateCommand('password_reset', 'Reset', 'Go {link}', '<a href="{link}">go</a>', $this->admin->id()->toString()),
        );
        self::assertSame('Reset', $this->settings->emailTemplate(EmailTemplateKind::PasswordReset)?->subject);

        (new ResetEmailTemplateCommandHandler($this->repo, $this->guard()))(
            new ResetEmailTemplateCommand('password_reset', $this->admin->id()->toString()),
        );
        self::assertNull($this->settings->emailTemplate(EmailTemplateKind::PasswordReset));
    }

    public function testMemberCannotChangeTemplates(): void
    {
        $this->expectException(AccessForbiddenException::class);
        (new UpdateEmailTemplateCommandHandler($this->repo, $this->guard()))(
            new UpdateEmailTemplateCommand('welcome', 'Hi', 'Hi', '<p>Hi</p>', $this->member->id()->toString()),
        );
    }

    public function testSendsTheEffectiveTemplateAsATest(): void
    {
        $mailer = $this->createMock(RegistrationMailer::class);
        $mailer->expects(self::once())
            ->method('send')
            ->with(
                self::callback(static fn(EmailTemplate $template): bool => $template->subject === 'default reset'),
                'me@example.com',
                'https://kanban.test/login',
                24,
            );

        (new SendTestEmailCommandHandler($this->repo, RegistrationTestDoubles::resolver(), $mailer, RegistrationTestDoubles::links(), $this->guard()))(
            new SendTestEmailCommand('password_reset', ' Me@Example.com ', $this->admin->id()->toString()),
        );
    }

    private function guard(): GlobalAdminGuard
    {
        $users = $this->createStub(UserRepository::class);
        $users->method('findById')->willReturnCallback(
            fn($id): ?User => match ($id->toString()) {
                $this->admin->id()->toString() => $this->admin,
                $this->member->id()->toString() => $this->member,
                default => null,
            },
        );

        return new GlobalAdminGuard($users);
    }
}
