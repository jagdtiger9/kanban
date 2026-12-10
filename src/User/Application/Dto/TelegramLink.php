<?php

declare(strict_types=1);

namespace App\User\Application\Dto;

final readonly class TelegramLink
{
    public function __construct(
        public ?string $link,
        public ?\DateTimeImmutable $expiresAt,
    ) {
    }

    public static function notConfigured(): self
    {
        return new self(null, null);
    }
}
