<?php

declare(strict_types=1);

namespace App\OAuth\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;

/** Dynamic client registration (RFC 7591): `client_name`, `redirect_uris` in the JSON body. */
final class RegisterClientCommand implements Command
{
    /**
     * @param array<mixed> $redirectUris
     */
    public function __construct(
        public string $clientName = '',
        public array $redirectUris = [],
    ) {
    }
}
