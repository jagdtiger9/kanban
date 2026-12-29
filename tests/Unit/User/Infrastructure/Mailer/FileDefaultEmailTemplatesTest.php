<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Infrastructure\Mailer;

use App\User\Domain\ValueObject\EmailTemplateKind;
use App\User\Infrastructure\Mailer\FileDefaultEmailTemplates;
use PHPUnit\Framework\TestCase;

final class FileDefaultEmailTemplatesTest extends TestCase
{
    public function testEveryKindHasABuiltInLetterThatPassesItsOwnRules(): void
    {
        $templates = new FileDefaultEmailTemplates(dirname(__DIR__, 5) . '/config/emails');

        foreach (EmailTemplateKind::cases() as $kind) {
            $template = $templates->get($kind);

            self::assertStringNotContainsString('Subject:', $template->subject);
            self::assertStringNotContainsString('Subject:', $template->markdown);
            self::assertNotSame('', $template->subject);
            self::assertTrue($template->hasLink(), $kind->value . ' must carry {link}');
        }

        self::assertSame('Confirm your Flowkeeper account', $templates->get(EmailTemplateKind::Confirmation)->subject);
    }
}
