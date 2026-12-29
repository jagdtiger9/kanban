<?php

declare(strict_types=1);

namespace App\User\Application\Service;

use App\User\Domain\ValueObject\EmailTemplate;

interface RegistrationMailer
{
    /** Fills {link} and {hours} in and sends the letter as html with a plain-text part. */
    public function send(EmailTemplate $template, string $to, string $link, int $hours): void;
}
