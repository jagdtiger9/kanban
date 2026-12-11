<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Messenger;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;

final class CommandTransactionException extends \RuntimeException
{
    public function __construct(Envelope $envelope, \Throwable $previous)
    {
        parent::__construct(
            sprintf(
                'Database transaction failed while handling %s (message id %d): %s',
                $envelope->getMessage()::class,
                spl_object_id($envelope->getMessage()),
                $previous->getMessage(),
            ),
            0,
            $previous
        );
    }

    /**
     * Back to the original exception: the middleware wraps handler failures, and
     * Messenger wraps them again in HandlerFailedException.
     */
    public static function unwrap(\Throwable $throwable): \Throwable
    {
        while (($throwable instanceof self || $throwable instanceof HandlerFailedException)
            && $throwable->getPrevious() !== null) {
            $throwable = $throwable->getPrevious();
        }

        return $throwable;
    }
}
