<?php

use Symfony\Component\DependencyInjection\Loader\Configurator\App;

use function Symfony\Component\DependencyInjection\Loader\Configurator\env;

return App::config([
    'framework' => [
        'mailer' => [
            'dsn' => env('MAILER_DSN'),
            'message_bus' => false,
            'envelope' => [
                'sender' => env('MAILER_FROM'),
            ],
            'headers' => [
                'From' => env('MAILER_FROM'),
            ]
        ],
    ],
]);
