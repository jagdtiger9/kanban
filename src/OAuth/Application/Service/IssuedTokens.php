<?php

declare(strict_types=1);

namespace App\OAuth\Application\Service;

/** The token response (RFC 6749 §5.1); the plain tokens exist only here, never stored. */
final readonly class IssuedTokens
{
    public function __construct(
        public string $accessToken,
        public string $refreshToken,
        public int $expiresIn,
    ) {
    }

    /** @return array{access_token: string, token_type: string, expires_in: int, refresh_token: string} */
    public function toArray(): array
    {
        return [
            'access_token' => $this->accessToken,
            'token_type' => 'Bearer',
            'expires_in' => $this->expiresIn,
            'refresh_token' => $this->refreshToken,
        ];
    }
}
