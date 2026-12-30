<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a seekable resource and answers a single-range "Range: bytes=..." request with 206,
 * which video players need to seek (Safari refuses to play video without it). The kernel's
 * ResponseListener calls prepare() with the current request, so controllers stay Request-free.
 */
final class RangeStreamedResponse extends StreamedResponse
{
    private int $offset = 0;

    private int $length;

    /**
     * @param resource $stream
     * @param array<string, string> $headers
     */
    public function __construct(
        private $stream,
        private readonly int $size,
        array $headers = [],
    ) {
        $this->length = $size;

        parent::__construct(
            function (): void {
                if ($this->offset > 0) {
                    fseek($this->stream, $this->offset);
                }
                $output = fopen('php://output', 'wb');
                if ($output !== false) {
                    stream_copy_to_stream($this->stream, $output, $this->length);
                    fclose($output);
                }
                fclose($this->stream);
            },
            Response::HTTP_OK,
            $headers + ['Accept-Ranges' => 'bytes', 'Content-Length' => (string)$size],
        );
    }

    public function prepare(Request $request): static
    {
        $range = $request->headers->get('Range');
        if ($range !== null && $request->isMethod('GET')) {
            $this->applyRange($range);
        }

        return parent::prepare($request);
    }

    private function applyRange(string $range): void
    {
        if (preg_match('/^bytes=(\d*)-(\d*)$/', trim($range), $matches) !== 1 || $matches[1] . $matches[2] === '') {
            return;
        }

        if ($matches[1] === '') {
            $start = max(0, $this->size - (int)$matches[2]);
            $end = $this->size - 1;
        } else {
            $start = (int)$matches[1];
            $end = $matches[2] === '' ? $this->size - 1 : min((int)$matches[2], $this->size - 1);
        }

        if ($start >= $this->size || $start > $end) {
            $this->setStatusCode(Response::HTTP_REQUESTED_RANGE_NOT_SATISFIABLE);
            $this->headers->set('Content-Range', sprintf('bytes */%d', $this->size));
            $this->headers->set('Content-Length', '0');
            $this->length = 0;

            return;
        }

        $this->offset = $start;
        $this->length = $end - $start + 1;
        $this->setStatusCode(Response::HTTP_PARTIAL_CONTENT);
        $this->headers->set('Content-Range', sprintf('bytes %d-%d/%d', $start, $end, $this->size));
        $this->headers->set('Content-Length', (string)$this->length);
    }
}
