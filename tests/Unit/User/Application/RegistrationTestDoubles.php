<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application;

use App\User\Application\Service\DefaultEmailTemplates;
use App\User\Application\Service\EmailTemplateResolver;
use App\User\Application\Service\FrontendLinks;
use App\User\Application\Service\RegistrationLetters;
use App\User\Application\Service\RegistrationMailer;
use App\User\Domain\Entity\RegistrationSettings;
use App\User\Domain\Repository\RegistrationSettingsRepository;
use App\User\Domain\ValueObject\EmailTemplate;
use App\User\Domain\ValueObject\EmailTemplateKind;

/** Shared by the registration handler tests: settings in memory, predictable links and letters. */
final class RegistrationTestDoubles
{
    public static function settingsRepository(RegistrationSettings $settings): RegistrationSettingsRepository
    {
        return new class ($settings) implements RegistrationSettingsRepository {
            public ?RegistrationSettings $saved = null;

            public function __construct(private RegistrationSettings $settings)
            {
            }

            public function get(): RegistrationSettings
            {
                return $this->settings;
            }

            public function save(RegistrationSettings $settings): void
            {
                $this->saved = $settings;
            }
        };
    }

    public static function resolver(): EmailTemplateResolver
    {
        return new EmailTemplateResolver(new class () implements DefaultEmailTemplates {
            public function get(EmailTemplateKind $kind): EmailTemplate
            {
                $name = match ($kind) {
                    EmailTemplateKind::Confirmation => 'confirmation',
                    EmailTemplateKind::PasswordReset => 'reset',
                    EmailTemplateKind::Welcome => 'welcome',
                };

                return new EmailTemplate('default ' . $name, 'Go {link}', '<a href="{link}">go</a>');
            }
        });
    }

    public static function letters(RegistrationMailer $mailer, ?RegistrationSettings $settings = null): RegistrationLetters
    {
        return new RegistrationLetters(
            self::settingsRepository($settings ?? RegistrationSettings::createDefault()),
            self::resolver(),
            $mailer,
            self::links(),
        );
    }

    public static function links(): FrontendLinks
    {
        return new class () implements FrontendLinks {
            public function confirmEmail(string $token): string
            {
                return 'https://kanban.test/confirm/' . $token;
            }

            public function resetPassword(string $token): string
            {
                return 'https://kanban.test/reset-password/' . $token;
            }

            public function login(): string
            {
                return 'https://kanban.test/login';
            }
        };
    }
}
