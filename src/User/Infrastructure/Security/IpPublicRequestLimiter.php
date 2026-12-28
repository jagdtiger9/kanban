<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Security;

use App\User\Application\Service\PublicRequestLimiter;
use App\User\Domain\Exception\TooManyRequestsException;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

/**
 * The limit lives in the database, so the factory is built per call instead of
 * being declared in framework.rate_limiter.
 */
#[AsAlias(PublicRequestLimiter::class)]
final readonly class IpPublicRequestLimiter implements PublicRequestLimiter
{
    public function __construct(
        private RequestStack $requestStack,
        #[Autowire(service: 'cache.rate_limiter')]
        private CacheItemPoolInterface $cache,
    ) {
    }

    public function consume(string $action, int $perHour): void
    {
        $factory = new RateLimiterFactory(
            ['id' => 'registration_' . $action, 'policy' => 'fixed_window', 'limit' => $perHour, 'interval' => '1 hour'],
            new CacheStorage($this->cache),
        );
        $ip = $this->requestStack->getCurrentRequest()?->getClientIp() ?? 'unknown';

        if (!$factory->create($ip)->consume()->isAccepted()) {
            throw new TooManyRequestsException('Too many requests. Try again in an hour.');
        }
    }
}
