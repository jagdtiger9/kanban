<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Infrastructure\Security;

use App\User\Domain\Exception\CaptchaFailedException;
use App\User\Infrastructure\Security\GoogleRecaptchaVerifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class GoogleRecaptchaVerifierTest extends TestCase
{
    public function testWithoutSecretTheCheckIsOff(): void
    {
        $client = new MockHttpClient(static fn() => throw new \LogicException('must not call Google'));

        (new GoogleRecaptchaVerifier($client, new RequestStack(), ''))->verify('', 'register');
        $this->addToAssertionCount(1);
    }

    public function testAcceptsAGoodScoreForTheRightAction(): void
    {
        $requestStack = new RequestStack();
        $requestStack->push(Request::create('/', server: ['REMOTE_ADDR' => '203.0.113.7']));
        $body = null;
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$body): JsonMockResponse {
            $body = $options['body'];

            return new JsonMockResponse(['success' => true, 'score' => 0.9, 'action' => 'register']);
        });

        (new GoogleRecaptchaVerifier($client, $requestStack, 'secret'))->verify('token', 'register');

        self::assertIsString($body);
        parse_str($body, $fields);
        self::assertSame(['secret' => 'secret', 'response' => 'token', 'remoteip' => '203.0.113.7'], $fields);
    }

    /**
     * @return iterable<string, array{string, MockResponse}>
     */
    public static function failures(): iterable
    {
        yield 'no token' => ['', new JsonMockResponse(['success' => true, 'score' => 0.9, 'action' => 'register'])];
        yield 'google says no' => ['token', new JsonMockResponse(['success' => false])];
        yield 'low score' => ['token', new JsonMockResponse(['success' => true, 'score' => 0.1, 'action' => 'register'])];
        yield 'other action' => ['token', new JsonMockResponse(['success' => true, 'score' => 0.9, 'action' => 'forgot_password'])];
        yield 'google is down' => ['token', new MockResponse('', ['http_code' => 500])];
    }

    #[DataProvider('failures')]
    public function testRejects(string $token, MockResponse $response): void
    {
        $verifier = new GoogleRecaptchaVerifier(new MockHttpClient($response), new RequestStack(), 'secret');

        $this->expectException(CaptchaFailedException::class);
        $verifier->verify($token, 'register');
    }
}
