<?php

declare(strict_types=1);

namespace App\OAuth\Infrastructure\Subscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * CSRF guard for "Allow" / "Deny" (RFC 6749 §10.12): the decision is accepted only from this
 * site's own pages. Browsers send Origin and Sec-Fetch-Site with every fetch POST. The request
 * needs at least one of them, and every one present must say "this origin" — so another origin,
 * including a sibling origin of the same site that SameSite=Lax cookies let through, is refused
 * before a code is issued, and so is a request that proves nothing.
 */
final class ConsentOriginSubscriber implements EventSubscriberInterface
{
    public const string ROUTE = 'api_oauth_authorize';

    public static function getSubscribedEvents(): array
    {
        // after routing (32), before the firewall (8)
        return [
            KernelEvents::REQUEST => ['__invoke', 16],
        ];
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $request->attributes->get('_route') !== self::ROUTE) {
            return;
        }

        $origin = $request->headers->get('Origin');
        $fetchSite = $request->headers->get('Sec-Fetch-Site');
        $sameOrigin = ($origin !== null || $fetchSite !== null)
            && ($origin === null || $origin === $request->getSchemeAndHttpHost())
            && ($fetchSite === null || $fetchSite === 'same-origin');
        if ($sameOrigin) {
            return;
        }

        $description = 'The decision must come from the consent screen of this site';
        $event->setResponse(new JsonResponse(
            ['error' => 'access_denied', 'error_description' => $description, 'message' => $description],
            Response::HTTP_FORBIDDEN,
            ['Cache-Control' => 'no-store'],
        ));
    }
}
