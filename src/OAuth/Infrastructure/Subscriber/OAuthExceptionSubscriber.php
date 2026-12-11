<?php

declare(strict_types=1);

namespace App\OAuth\Infrastructure\Subscriber;

use App\OAuth\Domain\Exception\ConnectionNotFoundException;
use App\OAuth\Domain\Exception\OAuthException;
use App\Shared\Infrastructure\Messenger\CommandTransactionException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * OAuth errors in the protocol's shape (RFC 6749 §5.2): `error` for the client,
 * `error_description` for people, plus `message` for the SPA's error display. Runs before
 * the shared API subscriber, so that one stays untouched.
 */
final class OAuthExceptionSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::EXCEPTION => ['__invoke', 10],
        ];
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $throwable = CommandTransactionException::unwrap($event->getThrowable());

        if ($throwable instanceof ConnectionNotFoundException) {
            $event->setResponse(new JsonResponse(['message' => $throwable->getMessage(), 'errors' => []], Response::HTTP_NOT_FOUND));

            return;
        }
        if (!$throwable instanceof OAuthException) {
            return;
        }

        $event->setResponse(new JsonResponse(
            [
                'error' => $throwable->error,
                'error_description' => $throwable->getMessage(),
                'message' => $throwable->getMessage(),
            ],
            $throwable->error === OAuthException::INVALID_CLIENT ? Response::HTTP_UNAUTHORIZED : Response::HTTP_BAD_REQUEST,
            ['Cache-Control' => 'no-store'],
        ));
    }
}
