<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Infrastructure\Mailer;

use App\User\Domain\ValueObject\EmailTemplate;
use App\User\Infrastructure\Mailer\MailerRegistrationMailer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class MailerRegistrationMailerTest extends TestCase
{
    public function testFillsPlaceholdersAndEscapesTheLinkInHtml(): void
    {
        $sent = null;
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())
            ->method('send')
            ->willReturnCallback(function (Email $email) use (&$sent): void {
                $sent = $email;
            });

        (new MailerRegistrationMailer($mailer))->send(
            new EmailTemplate('Valid {hours}h', "Open {link}\nValid {hours} hours", '<a href="{link}">open</a> {hours}'),
            'alice@example.com',
            'https://kanban.test/confirm/a?b=1&c=2',
            24,
        );

        self::assertInstanceOf(Email::class, $sent);
        self::assertSame('alice@example.com', $sent->getTo()[0]->getAddress());
        self::assertSame('Valid 24h', $sent->getSubject());
        self::assertSame("Open https://kanban.test/confirm/a?b=1&c=2\nValid 24 hours", $sent->getTextBody());
        self::assertSame('<a href="https://kanban.test/confirm/a?b=1&amp;c=2">open</a> 24', $sent->getHtmlBody());
    }
}
