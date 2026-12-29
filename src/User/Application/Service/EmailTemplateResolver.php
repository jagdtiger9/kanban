<?php

declare(strict_types=1);

namespace App\User\Application\Service;

use App\User\Domain\Entity\RegistrationSettings;
use App\User\Domain\ValueObject\EmailTemplate;
use App\User\Domain\ValueObject\EmailTemplateKind;

final readonly class EmailTemplateResolver
{
    public function __construct(
        private DefaultEmailTemplates $defaults,
    ) {
    }

    public function resolve(RegistrationSettings $settings, EmailTemplateKind $kind): EmailTemplate
    {
        return $settings->emailTemplate($kind) ?? $this->defaults->get($kind);
    }

    public function builtIn(EmailTemplateKind $kind): EmailTemplate
    {
        return $this->defaults->get($kind);
    }
}
