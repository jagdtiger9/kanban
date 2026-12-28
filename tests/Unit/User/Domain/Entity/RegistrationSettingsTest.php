<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Domain\Entity;

use App\User\Domain\Entity\RegistrationSettings;
use App\User\Domain\Exception\InvalidRegistrationSettingsException;
use App\User\Domain\ValueObject\EmailTemplate;
use App\User\Domain\ValueObject\EmailTemplateKind;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RegistrationSettingsTest extends TestCase
{
    public function testDefaults(): void
    {
        $settings = RegistrationSettings::createDefault();

        self::assertSame(RegistrationSettings::ID, $settings->id());
        self::assertSame(5, $settings->requestsPerHour());
        self::assertSame(24, $settings->linkTtlHours());
        self::assertSame(25, $settings->unconfirmedTtlHours());
        foreach (EmailTemplateKind::cases() as $kind) {
            self::assertNull($settings->emailTemplate($kind));
        }
    }

    public function testUpdate(): void
    {
        $settings = RegistrationSettings::createDefault();
        $settings->update(10, 48, 48);

        self::assertSame(10, $settings->requestsPerHour());
        self::assertSame(48, $settings->linkTtlHours());
        self::assertSame(48, $settings->unconfirmedTtlHours());
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function invalidNumbers(): iterable
    {
        yield 'no requests' => [0, 24, 25];
        yield 'too many requests' => [RegistrationSettings::MAX_REQUESTS_PER_HOUR + 1, 24, 25];
        yield 'no link lifetime' => [5, 0, 25];
        yield 'link lifetime too long' => [5, RegistrationSettings::MAX_TTL_HOURS + 1, RegistrationSettings::MAX_TTL_HOURS];
        yield 'account dies before its link' => [5, 24, 23];
    }

    #[DataProvider('invalidNumbers')]
    public function testRejectsInvalidNumbers(int $requests, int $link, int $unconfirmed): void
    {
        $settings = RegistrationSettings::createDefault();

        $this->expectException(InvalidRegistrationSettingsException::class);
        $settings->update($requests, $link, $unconfirmed);
    }

    public function testStoresAndResetsTemplates(): void
    {
        $settings = RegistrationSettings::createDefault();
        $settings->setEmailTemplate(EmailTemplateKind::Confirmation, new EmailTemplate('Confirm', 'Open {link}', '<a href="{link}">open</a>'));

        $template = $settings->emailTemplate(EmailTemplateKind::Confirmation);
        self::assertNotNull($template);
        self::assertSame('Confirm', $template->subject);
        self::assertSame('Open {link}', $template->markdown);
        self::assertSame('<a href="{link}">open</a>', $template->html);
        self::assertNull($settings->emailTemplate(EmailTemplateKind::Welcome));

        $settings->resetEmailTemplate(EmailTemplateKind::Confirmation);
        self::assertNull($settings->emailTemplate(EmailTemplateKind::Confirmation));
    }

    public function testLettersWithATokenMustCarryTheLink(): void
    {
        $settings = RegistrationSettings::createDefault();

        $this->expectException(InvalidRegistrationSettingsException::class);
        $settings->setEmailTemplate(EmailTemplateKind::PasswordReset, new EmailTemplate('Reset', 'No link here', '<p>No link</p>'));
    }

    public function testWelcomeLetterMayGoWithoutTheLink(): void
    {
        $settings = RegistrationSettings::createDefault();
        $settings->setEmailTemplate(EmailTemplateKind::Welcome, new EmailTemplate('Hi', 'Welcome', '<p>Welcome</p>'));

        self::assertSame('Hi', $settings->emailTemplate(EmailTemplateKind::Welcome)?->subject);
    }
}
