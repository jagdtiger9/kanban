<?php

declare(strict_types=1);

namespace App\OAuth\Application\Port;

use App\OAuth\Domain\Exception\OAuthException;

/**
 * The resources this server issues tokens for (RFC 8707). OAuth does not know what they
 * are: a resource is just the absolute URL a token is bound to.
 */
interface ProtectedResources
{
    /**
     * The requested resource, or the default one when the client sent none.
     *
     * @throws OAuthException invalid_target for a resource this server does not protect
     */
    public function resolve(?string $requested): string;
}
