<?php

declare(strict_types=1);

namespace App\User\Application\Service;

use App\User\Domain\ValueObject\EmailTemplate;
use App\User\Domain\ValueObject\EmailTemplateKind;

/** Built-in letters, used until an admin saves their own. */
interface DefaultEmailTemplates
{
    public function get(EmailTemplateKind $kind): EmailTemplate;
}
