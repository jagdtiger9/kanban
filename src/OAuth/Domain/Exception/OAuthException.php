<?php

declare(strict_types=1);

namespace App\OAuth\Domain\Exception;

/**
 * An OAuth protocol error (RFC 6749 §5.2, RFC 7591 §3.2.2): the `error` code is part of the
 * contract with the client, the description is for people.
 */
final class OAuthException extends \DomainException
{
    public const string INVALID_REQUEST = 'invalid_request';
    public const string INVALID_CLIENT = 'invalid_client';
    public const string INVALID_GRANT = 'invalid_grant';
    public const string UNSUPPORTED_GRANT_TYPE = 'unsupported_grant_type';
    public const string UNSUPPORTED_RESPONSE_TYPE = 'unsupported_response_type';
    public const string INVALID_TARGET = 'invalid_target';
    public const string INVALID_REDIRECT_URI = 'invalid_redirect_uri';
    public const string INVALID_CLIENT_METADATA = 'invalid_client_metadata';

    public function __construct(public readonly string $error, string $description)
    {
        parent::__construct($description);
    }

    public static function invalidRequest(string $description): self
    {
        return new self(self::INVALID_REQUEST, $description);
    }

    public static function invalidGrant(string $description): self
    {
        return new self(self::INVALID_GRANT, $description);
    }
}
