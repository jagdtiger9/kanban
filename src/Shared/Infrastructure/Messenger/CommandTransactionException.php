<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Messenger;

use Symfony\Component\Messenger\Envelope;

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
}
