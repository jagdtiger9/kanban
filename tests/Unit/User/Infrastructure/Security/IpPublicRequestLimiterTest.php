<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Infrastructure\Security;

use App\User\Domain\Exception\TooManyRequestsException;
use App\User\Infrastructure\Security\IpPublicRequestLimiter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class IpPublicRequestLimiterTest extends TestCase
{
    public function testTheRequestOverTheLimitIsRefused(): void
    {
        $limiter = new IpPublicRequestLimiter($this->requestFrom('203.0.113.7'), new ArrayAdapter());

        for ($i = 0; $i < 5; ++$i) {
            $limiter->consume('register', 5);
        }

        $this->expectException(TooManyRequestsException::class);
        $limiter->consume('register', 5);
    }

    public function testCountsPerIpAndPerAction(): void
    {
        $cache = new ArrayAdapter();
        $first = new IpPublicRequestLimiter($this->requestFrom('203.0.113.7'), $cache);
        $second = new IpPublicRequestLimiter($this->requestFrom('203.0.113.8'), $cache);

        $first->consume('register', 1);
        $first->consume('forgot_password', 1);
        $second->consume('register', 1);

        $this->expectException(TooManyRequestsException::class);
        $first->consume('register', 1);
    }

    private function requestFrom(string $ip): RequestStack
    {
        $stack = new RequestStack();
        $stack->push(Request::create('/', server: ['REMOTE_ADDR' => $ip]));

        return $stack;
    }
}
