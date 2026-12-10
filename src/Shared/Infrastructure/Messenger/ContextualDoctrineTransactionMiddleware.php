<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Messenger;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Messenger\DoctrineTransactionMiddleware;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\Middleware\StackInterface;

final class ContextualDoctrineTransactionMiddleware extends DoctrineTransactionMiddleware
{
    protected function handleForManager(EntityManagerInterface $entityManager, Envelope $envelope, StackInterface $stack): Envelope
    {
        try {
            return parent::handleForManager($entityManager, $envelope, $stack);
        } catch (\Throwable $exception) {
            if ($exception instanceof UnrecoverableMessageHandlingException) {
                throw $exception;
            }

            throw new CommandTransactionException($envelope, $exception);
        }
    }
}
