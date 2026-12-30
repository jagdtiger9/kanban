<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Http\RangeStreamedResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class RangeStreamedResponseTest extends TestCase
{
    private const string CONTENT = '0123456789';

    public function testWithoutRangeSendsWholeFile(): void
    {
        [$response, $body] = $this->send(null);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('bytes', $response->headers->get('Accept-Ranges'));
        self::assertSame('10', $response->headers->get('Content-Length'));
        self::assertSame(self::CONTENT, $body);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function ranges(): iterable
    {
        yield 'closed' => ['bytes=2-4', 'bytes 2-4/10', '234'];
        yield 'open end' => ['bytes=7-', 'bytes 7-9/10', '789'];
        yield 'suffix' => ['bytes=-3', 'bytes 7-9/10', '789'];
        yield 'end past size' => ['bytes=8-100', 'bytes 8-9/10', '89'];
    }

    #[DataProvider('ranges')]
    public function testRangeSendsPartialContent(string $range, string $contentRange, string $expected): void
    {
        [$response, $body] = $this->send($range);

        self::assertSame(206, $response->getStatusCode());
        self::assertSame($contentRange, $response->headers->get('Content-Range'));
        self::assertSame((string)strlen($expected), $response->headers->get('Content-Length'));
        self::assertSame($expected, $body);
    }

    public function testUnsatisfiableRangeIsRefused(): void
    {
        [$response, $body] = $this->send('bytes=10-');

        self::assertSame(416, $response->getStatusCode());
        self::assertSame('bytes */10', $response->headers->get('Content-Range'));
        self::assertSame('', $body);
    }

    public function testMalformedRangeIsIgnored(): void
    {
        [$response, $body] = $this->send('bytes=1-2,5-6');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(self::CONTENT, $body);
    }

    /**
     * @return array{RangeStreamedResponse, string}
     */
    private function send(?string $range): array
    {
        $stream = fopen('php://memory', 'w+b');
        self::assertNotFalse($stream);
        fwrite($stream, self::CONTENT);
        rewind($stream);

        $request = Request::create('/file');
        if ($range !== null) {
            $request->headers->set('Range', $range);
        }
        $response = new RangeStreamedResponse($stream, strlen(self::CONTENT), ['Content-Type' => 'video/mp4']);
        $response->prepare($request);

        ob_start();
        $response->sendContent();

        return [$response, (string)ob_get_clean()];
    }
}
