<?php

declare(strict_types=1);

namespace App\User\Domain\ValueObject;

enum EmailTemplateKind: string
{
    case Confirmation = 'confirmation';
    case PasswordReset = 'password_reset';
    case Welcome = 'welcome';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn(self $kind): string => $kind->value, self::cases());
    }

    /** Confirmation and reset letters are useless without the link they carry. */
    public function requiresLink(): bool
    {
        return $this !== self::Welcome;
    }
}
