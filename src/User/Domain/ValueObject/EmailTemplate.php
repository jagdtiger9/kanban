<?php

declare(strict_types=1);

namespace App\User\Domain\ValueObject;

use App\User\Domain\Exception\InvalidRegistrationSettingsException;

/**
 * An email letter as the admin wrote it: markdown is edited and doubles as the plain-text
 * part, html is rendered from it by the admin UI. Placeholders: {link}, {hours}.
 */
final readonly class EmailTemplate
{
    public const string LINK = '{link}';
    public const string HOURS = '{hours}';

    public function __construct(
        public string $subject,
        public string $markdown,
        public string $html,
    ) {
        if (trim($subject) === '' || trim($markdown) === '' || trim($html) === '') {
            throw new InvalidRegistrationSettingsException('Email subject, markdown and html must not be empty');
        }
    }

    public function hasLink(): bool
    {
        return str_contains($this->markdown, self::LINK) && str_contains($this->html, self::LINK);
    }

    /**
     * @return array{subject: string, markdown: string, html: string}
     */
    public function toArray(): array
    {
        return ['subject' => $this->subject, 'markdown' => $this->markdown, 'html' => $this->html];
    }
}
