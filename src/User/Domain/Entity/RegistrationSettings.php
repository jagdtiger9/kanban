<?php

declare(strict_types=1);

namespace App\User\Domain\Entity;

use App\User\Domain\Exception\InvalidRegistrationSettingsException;
use App\User\Domain\ValueObject\EmailTemplate;
use App\User\Domain\ValueObject\EmailTemplateKind;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Site-wide registration settings, one row. Templates left unset fall back to the
 * built-in letters, so an empty table is a valid configuration.
 */
#[ORM\Entity]
#[ORM\Table(name: 'registration_settings')]
class RegistrationSettings
{
    public const int ID = 1;
    public const int DEFAULT_REQUESTS_PER_HOUR = 5;
    public const int DEFAULT_LINK_TTL_HOURS = 24;
    public const int DEFAULT_UNCONFIRMED_TTL_HOURS = 25;
    public const int MAX_REQUESTS_PER_HOUR = 1000;
    public const int MAX_TTL_HOURS = 720;

    #[ORM\Id]
    #[ORM\Column(type: Types::SMALLINT)]
    private int $id;

    #[ORM\Column(type: Types::INTEGER)]
    private int $requestsPerHour;

    #[ORM\Column(type: Types::INTEGER)]
    private int $linkTtlHours;

    #[ORM\Column(type: Types::INTEGER)]
    private int $unconfirmedTtlHours;

    /** @var array<string, array{subject: string, markdown: string, html: string}> */
    #[ORM\Column(type: Types::JSON, options: ['jsonb' => true, 'default' => '{}'])]
    private array $emailTemplates;

    private function __construct()
    {
        $this->id = self::ID;
        $this->requestsPerHour = self::DEFAULT_REQUESTS_PER_HOUR;
        $this->linkTtlHours = self::DEFAULT_LINK_TTL_HOURS;
        $this->unconfirmedTtlHours = self::DEFAULT_UNCONFIRMED_TTL_HOURS;
        $this->emailTemplates = [];
    }

    public static function createDefault(): self
    {
        return new self();
    }

    public function id(): int
    {
        return $this->id;
    }

    public function requestsPerHour(): int
    {
        return $this->requestsPerHour;
    }

    public function linkTtlHours(): int
    {
        return $this->linkTtlHours;
    }

    public function unconfirmedTtlHours(): int
    {
        return $this->unconfirmedTtlHours;
    }

    /**
     * An unconfirmed account must outlive its confirmation link, otherwise a user could
     * open a still valid link to an account that is already gone.
     */
    public function update(int $requestsPerHour, int $linkTtlHours, int $unconfirmedTtlHours): void
    {
        if ($requestsPerHour < 1 || $requestsPerHour > self::MAX_REQUESTS_PER_HOUR) {
            throw new InvalidRegistrationSettingsException('Requests per hour is out of range');
        }
        if ($linkTtlHours < 1 || $linkTtlHours > self::MAX_TTL_HOURS
            || $unconfirmedTtlHours < 1 || $unconfirmedTtlHours > self::MAX_TTL_HOURS) {
            throw new InvalidRegistrationSettingsException('Lifetime is out of range');
        }
        if ($unconfirmedTtlHours < $linkTtlHours) {
            throw new InvalidRegistrationSettingsException('Unconfirmed accounts must live at least as long as the link');
        }

        $this->requestsPerHour = $requestsPerHour;
        $this->linkTtlHours = $linkTtlHours;
        $this->unconfirmedTtlHours = $unconfirmedTtlHours;
    }

    public function emailTemplate(EmailTemplateKind $kind): ?EmailTemplate
    {
        $stored = $this->emailTemplates[$kind->value] ?? null;

        return $stored === null ? null : new EmailTemplate($stored['subject'], $stored['markdown'], $stored['html']);
    }

    public function setEmailTemplate(EmailTemplateKind $kind, EmailTemplate $template): void
    {
        if ($kind->requiresLink() && !$template->hasLink()) {
            throw new InvalidRegistrationSettingsException('This email must contain the {link} placeholder');
        }

        $this->emailTemplates[$kind->value] = $template->toArray();
    }

    public function resetEmailTemplate(EmailTemplateKind $kind): void
    {
        unset($this->emailTemplates[$kind->value]);
    }
}
