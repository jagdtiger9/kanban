<?php

declare(strict_types=1);

namespace App\OAuth\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;

/** The token endpoint (RFC 6749 §4.1.3, §6): form fields as the client sends them. */
final class IssueTokenCommand implements Command
{
    public const string GRANT_AUTHORIZATION_CODE = 'authorization_code';
    public const string GRANT_REFRESH_TOKEN = 'refresh_token';

    public function __construct(
        public string $grantType = '',
        public string $clientId = '',
        public string $code = '',
        public string $redirectUri = '',
        public string $codeVerifier = '',
        public string $refreshToken = '',
        public string $resource = '',
    ) {
    }
}
