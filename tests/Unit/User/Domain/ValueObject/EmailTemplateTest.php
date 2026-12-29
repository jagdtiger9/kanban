<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Domain\ValueObject;

use App\User\Domain\Exception\InvalidRegistrationSettingsException;
use App\User\Domain\ValueObject\EmailTemplate;
use App\User\Domain\ValueObject\EmailTemplateKind;
use PHPUnit\Framework\TestCase;

final class EmailTemplateTest extends TestCase
{
    public function testLinkMustBeInBothParts(): void
    {
        self::assertTrue((new EmailTemplate('s', 'Go {link}', '<a href="{link}">go</a>'))->hasLink());
        self::assertFalse((new EmailTemplate('s', 'Go {link}', '<p>go</p>'))->hasLink());
        self::assertFalse((new EmailTemplate('s', 'Go', '<a href="{link}">go</a>'))->hasLink());
    }

    public function testRejectsEmptyParts(): void
    {
        $this->expectException(InvalidRegistrationSettingsException::class);
        new EmailTemplate('  ', 'body', '<p>body</p>');
    }

    public function testToArray(): void
    {
        self::assertSame(
            ['subject' => 's', 'markdown' => 'm', 'html' => 'h'],
            (new EmailTemplate('s', 'm', 'h'))->toArray(),
        );
    }

    public function testKinds(): void
    {
        self::assertSame(['confirmation', 'password_reset', 'welcome'], EmailTemplateKind::values());
        self::assertTrue(EmailTemplateKind::Confirmation->requiresLink());
        self::assertTrue(EmailTemplateKind::PasswordReset->requiresLink());
        self::assertFalse(EmailTemplateKind::Welcome->requiresLink());
    }
}
