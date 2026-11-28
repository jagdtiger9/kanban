<?php

use Symfony\Component\DependencyInjection\Loader\Configurator\App;

// OAuth 2.1 authorization server for web connectors (src/OAuth, mk TZ tz_oauth01).
return App::config([
    'parameters' => [
        // paths on this site that tokens are issued for (RFC 8707); the first is the default
        'oauth.resource_paths' => ['/api/mcp'],
    ],
    'framework' => [
        'rate_limiter' => [
            'limiters' => [
                // per client IP: dynamic client registration is public
                'oauth_register' => [
                    'policy' => 'fixed_window',
                    'limit' => 20,
                    'interval' => '1 hour',
                    'lock_factory' => null,
                ],
            ],
        ],
    ],
]);
