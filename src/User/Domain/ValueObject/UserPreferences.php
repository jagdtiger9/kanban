<?php

declare(strict_types=1);

namespace App\User\Domain\ValueObject;

/**
 * Personal UI preferences, stored as one JSON document on the user.
 * Missing keys fall back to defaults, so new preferences need no migration.
 */
final readonly class UserPreferences
{
    private const string NOTIFICATIONS_KEEP_OPEN = 'notificationsKeepOpen';

    public function __construct(
        public bool $notificationsKeepOpen = false,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            notificationsKeepOpen: ($data[self::NOTIFICATIONS_KEEP_OPEN] ?? false) === true,
        );
    }

    /**
     * @return array{notificationsKeepOpen: bool}
     */
    public function toArray(): array
    {
        return [
            self::NOTIFICATIONS_KEEP_OPEN => $this->notificationsKeepOpen,
        ];
    }
}
