<?php

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Aljerom\SymfonyBoilerplate\DomainEvents\EventRepositoryInterface;
use App\Shared\Application\Media\ImageProcessor;
use App\Shared\Application\Storage\FileStorage;
use App\Shared\Infrastructure\Doctrine\DoctrineEventRepository;
use App\Shared\Infrastructure\Media\GdImageProcessor;
use App\Shared\Infrastructure\Storage\LocalFileStorage;
use App\UserEvent\Domain\Service\RecipientResolver;
use App\UserEvent\Domain\Service\Rule\CardAssignedRule;
use App\UserEvent\Domain\Service\Rule\CardCreatedRule;
use App\UserEvent\Domain\Service\Rule\CardExecutorAssignedRule;
use App\UserEvent\Domain\Service\Rule\CardExecutorUnassignedRule;
use App\UserEvent\Domain\Service\Rule\CardUnassignedRule;
use App\UserEvent\Domain\Service\Rule\CommentCreatedRule;
use App\UserEvent\Domain\Service\Rule\ProjectArchivedRule;
use App\UserEvent\Domain\Service\Rule\ProjectMemberAddedRule;
use App\UserEvent\Domain\Service\Rule\ProjectMemberRoleChangedRule;
use App\UserEvent\Domain\Service\Rule\ProjectRestoredRule;
use App\UserEvent\Domain\Service\Rule\UserDisplayNameChangedRule;
use Redis;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\RedisSessionHandler;

use function Symfony\Component\DependencyInjection\Loader\Configurator\env;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

# This file is the entry point to configure your own services.
# Files in the packages/ subdirectory configure your dependencies.

return App::config([
    'parameters' => [
        'security.remember_me.name' => 'remember_me',
        'security.login_check.url' => 'login_check',
        'frontend_url' => env('FRONTEND_URL'),
        'media_dir' => '%kernel.project_dir%/%env(MEDIA_DIR)%',
        'centrifugo_ws_url' => env('CENTRIFUGO_WS_URL'),
        'centrifugo_token_secret' => env('CENTRIFUGO_TOKEN_SECRET'),
        'centrifugo_url' => env('CENTRIFUGO_URL'),
        'centrifugo_api_key' => env('CENTRIFUGO_API_KEY'),
        'mailer.mailer_from' => env('MAILER_FROM'),
        'telegram_bot_username' => env('TELEGRAM_BOT_USERNAME'),
    ],
    'services' => [
        // default configuration for services in *this* file
        '_defaults' => [
            'autowire' => true,
            'autoconfigure' => true,
            'bind' => [
                '$mailerFrom' => '%env(MAILER_FROM)%',
            ]
        ],
        // makes classes in src/ available to be used as services
        // this creates a service per class whose id is the fully-qualified class name
        'App\\' => ['resource' => '../src/'],

        RecipientResolver::class => [
            'arguments' => [
                [
                    service(CardCreatedRule::class),
                    service(CardAssignedRule::class),
                    service(CardUnassignedRule::class),
                    service(CardExecutorAssignedRule::class),
                    service(CardExecutorUnassignedRule::class),
                    service(CommentCreatedRule::class),
                    service(ProjectMemberAddedRule::class),
                    service(ProjectMemberRoleChangedRule::class),
                    service(ProjectArchivedRule::class),
                    service(ProjectRestoredRule::class),
                    service(UserDisplayNameChangedRule::class),
                ]
            ],
        ],

        Redis::class => [
            'class' => Redis::class,
            'calls' => [
                ['connect', [env('REDIS_HOST'), env('REDIS_PORT')]],
            ],
        ],
        RedisSessionHandler::class => [
            'arguments' => [service(Redis::class)],
        ],

        EventRepositoryInterface::class => ['alias' => DoctrineEventRepository::class],

        LocalFileStorage::class => [
            'arguments' => ['$directory' => '%media_dir%'],
        ],
        FileStorage::class => ['alias' => LocalFileStorage::class],

        ImageProcessor::class => ['alias' => GdImageProcessor::class],
    ],
]);
