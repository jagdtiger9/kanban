<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Application;

use App\OAuth\Application\Port\ProtectedResources;
use App\OAuth\Domain\Exception\OAuthException;

final class FixedProtectedResources implements ProtectedResources
{
    public const string RESOURCE = 'https://kanban.example/api/mcp';

    public function resolve(?string $requested): string
    {
        if ($requested !== null && $requested !== self::RESOURCE) {
            throw new OAuthException(OAuthException::INVALID_TARGET, 'Unknown resource');
        }

        return self::RESOURCE;
    }
}
