<?php

declare(strict_types=1);

namespace App\Mcp\Infrastructure\Security;

use App\Mcp\Application\Service\McpTokenVerifier;
use App\Mcp\Domain\ValueObject\McpTokenFormat;
use App\Shared\Application\Security\AccessTokenVerifier;
use App\Shared\Infrastructure\Security\SecurityUser;
use App\User\Domain\Repository\UserRepository;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Stateless Bearer authentication for the `mcp` firewall, plus the MCP rate limits: failed
 * attempts per IP and requests per user. A manual `knb_...` token is checked here; any other
 * token goes to the AccessTokenVerifier implementations (OAuth access tokens). A refusal
 * points the client to the resource metadata, where OAuth discovery starts.
 */
final class McpTokenAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    /**
     * @param iterable<AccessTokenVerifier> $accessTokenVerifiers
     */
    public function __construct(
        private McpTokenVerifier $verifier,
        #[AutowireIterator(AccessTokenVerifier::TAG)]
        private iterable $accessTokenVerifiers,
        private UserRepository $userRepository,
        #[Autowire(service: 'limiter.mcp_requests')]
        private RateLimiterFactoryInterface $requestLimiter,
        #[Autowire(service: 'limiter.mcp_failed_auth')]
        private RateLimiterFactoryInterface $failedAuthLimiter,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return true;
    }

    public function authenticate(Request $request): Passport
    {
        $failedAuth = $this->failedAuthLimiter->create($request->getClientIp() ?? 'unknown');
        $failedState = $failedAuth->consume(0);
        if ($failedState->getRemainingTokens() === 0) {
            throw new TooManyMcpRequestsException(self::retryAfter($failedState));
        }

        $token = $this->bearerToken($request);
        if ($token === '') {
            // no token is not a wrong guess: an OAuth client starts exactly like this
            throw new CustomUserMessageAuthenticationException('MCP token required');
        }

        $userId = $this->userOf($token, McpResource::resource($request));
        if ($userId === null) {
            $failedAuth->consume();

            throw new CustomUserMessageAuthenticationException('Invalid or expired MCP token');
        }

        $requests = $this->requestLimiter->create($userId->toString())->consume();
        if (!$requests->isAccepted()) {
            throw new TooManyMcpRequestsException(self::retryAfter($requests));
        }

        return new SelfValidatingPassport(new UserBadge($userId->toString(), function (string $id): SecurityUser {
            $user = $this->userRepository->findById(Uuid::fromString($id));
            if ($user === null || !$user->isConfirmed() || $user->isDeleted()) {
                throw new UserNotFoundException('MCP token owner is missing, unconfirmed or deleted');
            }

            return SecurityUser::fromUser($user);
        }));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        if ($exception instanceof TooManyMcpRequestsException) {
            return new JsonResponse(
                ['message' => $exception->getMessageKey()],
                Response::HTTP_TOO_MANY_REQUESTS,
                ['Retry-After' => (string)$exception->retryAfterSeconds()],
            );
        }

        return self::unauthorized($request, $exception instanceof CustomUserMessageAuthenticationException
            ? $exception->getMessageKey()
            : 'Invalid or expired MCP token');
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return self::unauthorized($request, 'MCP token required');
    }

    private function userOf(string $token, string $resource): ?UuidInterface
    {
        if ($token === '') {
            return null;
        }
        if (McpTokenFormat::isManual($token)) {
            return $this->verifier->verify($token);
        }
        foreach ($this->accessTokenVerifiers as $accessTokenVerifier) {
            $userId = $accessTokenVerifier->verify($token, $resource);
            if ($userId !== null) {
                return $userId;
            }
        }

        return null;
    }

    private function bearerToken(Request $request): string
    {
        $header = (string)$request->headers->get('Authorization', '');

        // auth scheme names are case-insensitive (RFC 9110 §11.1)
        return strncasecmp($header, 'Bearer ', 7) === 0 ? trim(substr($header, 7)) : '';
    }

    /** Step 1 of the OAuth flow: the refusal names where to read about this resource (RFC 9728). */
    private static function unauthorized(Request $request, string $message): JsonResponse
    {
        return new JsonResponse(['message' => $message], Response::HTTP_UNAUTHORIZED, [
            'WWW-Authenticate' => sprintf('Bearer resource_metadata="%s"', McpResource::metadataUrl($request)),
        ]);
    }

    private static function retryAfter(RateLimit $limit): int
    {
        return max(1, $limit->getRetryAfter()->getTimestamp() - time());
    }
}
