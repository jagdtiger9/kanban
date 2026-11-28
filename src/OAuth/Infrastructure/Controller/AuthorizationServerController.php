<?php

declare(strict_types=1);

namespace App\OAuth\Infrastructure\Controller;

use Aljerom\SymfonyBoilerplate\CQRS\CommandBus;
use App\OAuth\Application\Message\Command\IssueTokenCommand;
use App\OAuth\Application\Message\Command\RegisterClientCommand;
use App\OAuth\Application\Service\IssuedTokens;
use App\OAuth\Domain\Exception\OAuthException;
use App\OAuth\Infrastructure\Http\OAuthEndpoints;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/** The public, machine-facing endpoints: metadata (step 3), registration (4), tokens (7, 9). */
final class AuthorizationServerController extends AbstractController
{
    public function __construct(
        private CommandBus $commandBus,
        private RequestStack $requestStack,
        #[Autowire(service: 'limiter.oauth_register')]
        private RateLimiterFactoryInterface $registerLimiter,
    ) {
    }

    public function metadata(string $issuerPath = ''): JsonResponse
    {
        return $this->json(OAuthEndpoints::metadata($this->request(), $issuerPath));
    }

    public function register(RegisterClientCommand $command): JsonResponse
    {
        $limit = $this->registerLimiter->create($this->request()->getClientIp() ?? 'unknown')->consume();
        if (!$limit->isAccepted()) {
            return $this->json(
                ['error' => 'too_many_requests', 'error_description' => 'Too many registrations, try again later'],
                Response::HTTP_TOO_MANY_REQUESTS,
                ['Retry-After' => (string)max(1, $limit->getRetryAfter()->getTimestamp() - time())],
            );
        }

        return $this->json($this->commandBus->dispatch($command), Response::HTTP_CREATED);
    }

    public function token(IssueTokenCommand $command): JsonResponse
    {
        /** @var IssuedTokens|OAuthException $result */
        $result = $this->commandBus->dispatch($command);
        if ($result instanceof OAuthException) {
            throw $result;
        }

        return $this->json($result->toArray(), Response::HTTP_OK, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }

    private function request(): Request
    {
        return $this->requestStack->getMainRequest() ?? throw new \LogicException('No request');
    }
}
