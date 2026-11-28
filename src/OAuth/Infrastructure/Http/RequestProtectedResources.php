<?php

declare(strict_types=1);

namespace App\OAuth\Infrastructure\Http;

use App\OAuth\Application\Port\ProtectedResources;
use App\OAuth\Domain\Exception\OAuthException;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The protected resources are paths on this site (config `oauth.resource_paths`), made
 * absolute with the host of the current request.
 */
#[AsAlias(ProtectedResources::class)]
final class RequestProtectedResources implements ProtectedResources
{
    /**
     * @param list<string> $paths the first one is the default
     */
    public function __construct(
        private RequestStack $requestStack,
        #[Autowire(param: 'oauth.resource_paths')]
        private array $paths,
    ) {
    }

    public function resolve(?string $requested): string
    {
        $request = $this->requestStack->getMainRequest();
        if ($request === null || $this->paths === []) {
            throw new \LogicException('Protected resources are resolved within an HTTP request');
        }
        $host = $request->getSchemeAndHttpHost();
        $known = array_map(static fn(string $path): string => $host . $path, $this->paths);

        if ($requested === null) {
            return $known[0];
        }
        // a trailing slash is the same resource to a client, not to a string comparison
        $requested = rtrim($requested, '/');
        if (!in_array($requested, $known, true)) {
            throw new OAuthException(OAuthException::INVALID_TARGET, 'Unknown resource: tokens are issued for ' . implode(', ', $known));
        }

        return $requested;
    }
}
