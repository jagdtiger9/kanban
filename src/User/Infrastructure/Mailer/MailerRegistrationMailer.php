<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Mailer;

use App\User\Application\Service\RegistrationMailer;
use App\User\Domain\ValueObject\EmailTemplate;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

#[AsAlias(RegistrationMailer::class)]
final readonly class MailerRegistrationMailer implements RegistrationMailer
{
    public function __construct(
        private MailerInterface $mailer,
    ) {
    }

    public function send(EmailTemplate $template, string $to, string $link, int $hours): void
    {
        $hoursText = (string)$hours;
        $plain = [EmailTemplate::LINK => $link, EmailTemplate::HOURS => $hoursText];
        $html = [EmailTemplate::LINK => htmlspecialchars($link, ENT_QUOTES), EmailTemplate::HOURS => $hoursText];

        $this->mailer->send(
            (new Email())
                ->to($to)
                ->subject(strtr($template->subject, $plain))
                ->text(strtr($template->markdown, $plain))
                ->html(strtr($template->html, $html)),
        );
    }
}
