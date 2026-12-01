<?php

declare(strict_types=1);

namespace App\Presence\Application\Service;

/**
 * Service-wide Centrifugo channel in the "app" namespace. Its presence lists
 * every active client of the service, regardless of the project being viewed.
 */
final class OnlineChannel
{
    public const CHANNEL = 'app:online';
}
