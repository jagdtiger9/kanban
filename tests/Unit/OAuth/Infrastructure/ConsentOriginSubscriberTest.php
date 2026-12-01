<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Infrastructure;

use App\OAuth\Infrastructure\Subscriber\ConsentOriginSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class ConsentOriginSubscriberTest extends TestCase
{
    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('accepted')]
    public function testSameOriginRequestsPass(array $headers): void
    {
        self::assertNull($this->handle(ConsentOriginSubscriber::ROUTE, $headers)?->getStatusCode());
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function accepted(): iterable
    {
        yield 'same origin' => [['Origin' => 'https://kanban.test', 'Sec-Fetch-Site' => 'same-origin']];
        yield 'origin only' => [['Origin' => 'https://kanban.test']];
        yield 'fetch metadata only' => [['Sec-Fetch-Site' => 'same-origin']];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('refused')]
    public function testForeignRequestsAreRefused(array $headers): void
    {
        $response = $this->handle(ConsentOriginSubscriber::ROUTE, $headers);

        self::assertSame(Response::HTTP_FORBIDDEN, $response?->getStatusCode());
        self::assertStringContainsString('access_denied', (string)$response->getContent());
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function refused(): iterable
    {
        yield 'other origin' => [['Origin' => 'https://evil.test']];
        yield 'sibling origin of the same site' => [['Origin' => 'https://other.kanban.test', 'Sec-Fetch-Site' => 'same-site']];
        yield 'opaque origin' => [['Origin' => 'null']];
        yield 'cross-site fetch without origin' => [['Sec-Fetch-Site' => 'cross-site']];
        yield 'http downgrade' => [['Origin' => 'http://kanban.test']];
        yield 'no origin proof at all' => [[]];
        yield 'same origin but cross-site fetch' => [['Origin' => 'https://kanban.test', 'Sec-Fetch-Site' => 'cross-site']];
        yield 'same-origin fetch from another origin' => [['Origin' => 'https://evil.test', 'Sec-Fetch-Site' => 'same-origin']];
    }

    public function testOtherRoutesAreNotChecked(): void
    {
        self::assertNull($this->handle('api_oauth_token', ['Origin' => 'https://evil.test']));
    }

    /**
     * @param array<string, string> $headers
     */
    private function handle(string $route, array $headers): ?Response
    {
        $request = Request::create('https://kanban.test/api/oauth/authorize', 'POST');
        $request->attributes->set('_route', $route);
        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }
        $kernel = $this->createStub(HttpKernelInterface::class);
        $event = new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST);

        (new ConsentOriginSubscriber())($event);

        return $event->getResponse();
    }
}
