<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Infrastructure\Security;

use App\User\Domain\Exception\TooManyRequestsException;
use App\User\Infrastructure\Security\IpPublicRequestLimiter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class IpPublicRequestLimiterTest extends TestCase
{
    public function testTheRequestOverTheLimitIsRefused(): void
    {
        $limiter = $this->limiterFrom('203.0.113.7', new ArrayAdapter(), new LockFactory(new InMemoryStore()));

        for ($i = 0; $i < 5; ++$i) {
            $limiter->consume(5);
        }

        $this->expectException(TooManyRequestsException::class);
        $limiter->consume(5);
    }

    public function testCountsPerIpInOneSharedBucket(): void
    {
        $cache = new ArrayAdapter();
        $lockFactory = new LockFactory(new InMemoryStore());
        $first = $this->limiterFrom('203.0.113.7', $cache, $lockFactory);
        $second = $this->limiterFrom('203.0.113.8', $cache, $lockFactory);

        $first->consume(2);
        $first->consume(2);
        $second->consume(2);

        $this->expectException(TooManyRequestsException::class);
        $first->consume(2);
    }

    private function limiterFrom(string $ip, ArrayAdapter $cache, LockFactory $lockFactory): IpPublicRequestLimiter
    {
        return new IpPublicRequestLimiter($this->requestFrom($ip), $cache, $lockFactory);
    }

    private function requestFrom(string $ip): RequestStack
    {
        $stack = new RequestStack();
        $stack->push(Request::create('/', server: ['REMOTE_ADDR' => $ip]));

        return $stack;
    }
}
