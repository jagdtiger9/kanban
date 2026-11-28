<?php

declare(strict_types=1);

namespace App\Mcp\Infrastructure\Controller;

use App\Mcp\Infrastructure\Security\McpResource;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Step 2 of the OAuth flow: GET /api/mcp/oauth-protected-resource tells a client
 * (ChatGPT, Claude) which resource it is talking to and who issues tokens for it. Public,
 * static, nothing from the database.
 */
final class ProtectedResourceController extends AbstractController
{
    public function __construct(private RequestStack $requestStack)
    {
    }

    public function metadata(): JsonResponse
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null) {
            throw new \LogicException('Protected resource metadata needs a request');
        }

        return new JsonResponse([
            'resource' => McpResource::resource($request),
            'authorization_servers' => [McpResource::authorizationServer($request)],
            'bearer_methods_supported' => ['header'],
        ]);
    }
}
