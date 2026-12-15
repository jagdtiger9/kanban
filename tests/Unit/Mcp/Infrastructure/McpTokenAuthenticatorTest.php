<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mcp\Infrastructure;

use App\Mcp\Application\Service\McpTokenVerifier;
use App\Mcp\Domain\ValueObject\McpToken;
use App\Mcp\Domain\ValueObject\McpTokenFormat;
use App\Mcp\Infrastructure\Security\McpTokenAuthenticator;
use App\Shared\Application\Security\AccessTokenVerifier;
use App\Tests\Unit\Mcp\Application\InMemoryMcpTokenRepository;
use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

final class McpTokenAuthenticatorTest extends TestCase
{
    public function testRefusalPointsToTheResourceMetadata(): void
    {
        $response = $this->authenticator([])->start(Request::create('https://kanban.example/api/mcp', 'POST'));

        self::assertSame(401, $response->getStatusCode());
        self::assertSame(
            'Bearer resource_metadata="https://kanban.example/api/mcp/oauth-protected-resource"',
            $response->headers->get('WWW-Authenticate'),
        );
    }

    public function testFailedTokenRefusalPointsToTheResourceMetadataToo(): void
    {
        $request = Request::create('https://kanban.example/api/mcp', 'POST');

        $response = $this->authenticator([])->onAuthenticationFailure($request, new AuthenticationException());

        self::assertStringContainsString('resource_metadata=', (string)$response->headers->get('WWW-Authenticate'));
    }

    public function testManualTokenIsCheckedByMcpItself(): void
    {
        $userId = Uuid::uuid4();
        $repository = new InMemoryMcpTokenRepository();
        $repository->save(new McpToken($userId, McpToken::hashSecret('secret'), new \DateTimeImmutable('2026-12-01')));
        $neverAsked = new RecordingAccessTokenVerifier(null);

        $passport = $this->authenticator([$neverAsked], $repository)
            ->authenticate($this->request(McpTokenFormat::compose($userId, 'secret')));

        self::assertSame($userId->toString(), $passport->getBadge(UserBadge::class)?->getUserIdentifier());
        self::assertSame([], $neverAsked->calls);
    }

    public function testOtherTokenGoesToTheAccessTokenVerifierWithTheResource(): void
    {
        $userId = Uuid::uuid4();
        $oauth = new RecordingAccessTokenVerifier($userId);

        $passport = $this->authenticator([$oauth])->authenticate($this->request('oauth-access-token'));

        self::assertSame($userId->toString(), $passport->getBadge(UserBadge::class)?->getUserIdentifier());
        self::assertSame([['oauth-access-token', 'https://kanban.example/api/mcp']], $oauth->calls);
    }

    public function testTheAuthSchemeIsCaseInsensitive(): void
    {
        $userId = Uuid::uuid4();
        $oauth = new RecordingAccessTokenVerifier($userId);
        $request = Request::create('https://kanban.example/api/mcp', 'POST', server: ['HTTP_AUTHORIZATION' => 'bEARER oauth-access-token']);

        $passport = $this->authenticator([$oauth])->authenticate($request);

        self::assertSame($userId->toString(), $passport->getBadge(UserBadge::class)?->getUserIdentifier());
        self::assertSame([['oauth-access-token', 'https://kanban.example/api/mcp']], $oauth->calls);
    }

    public function testMissingTokenIsReportedAsMissing(): void
    {
        try {
            $this->authenticator([])->authenticate(Request::create('https://kanban.example/api/mcp', 'POST'));
            self::fail('Expected a refusal');
        } catch (CustomUserMessageAuthenticationException $e) {
            self::assertSame('MCP token required', $e->getMessageKey());
        }
    }

    public function testUnknownTokenIsRefused(): void
    {
        $this->expectException(AuthenticationException::class);

        $this->authenticator([new RecordingAccessTokenVerifier(null)])->authenticate($this->request('oauth-access-token'));
    }

    public function testWithoutAccessTokenVerifiersOnlyManualTokensWork(): void
    {
        $this->expectException(AuthenticationException::class);

        $this->authenticator([])->authenticate($this->request('oauth-access-token'));
    }

    public function testDeletedUserTokenOwnerIsRefused(): void
    {
        $userId = Uuid::uuid4();
        $oauth = new RecordingAccessTokenVerifier($userId);
        $user = User::create($userId, 'alice@example.com', 'hash', 'Alice');
        $user->confirmAccount();
        $user->delete();
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturn($user);

        $passport = $this->authenticator([$oauth], userRepository: $userRepository)
            ->authenticate($this->request('oauth-access-token'));

        $this->expectException(UserNotFoundException::class);
        $passport->getUser();
    }

    private function request(string $token): Request
    {
        return Request::create('https://kanban.example/api/mcp', 'POST', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);
    }

    /**
     * @param list<AccessTokenVerifier> $accessTokenVerifiers
     */
    private function authenticator(
        array $accessTokenVerifiers,
        ?InMemoryMcpTokenRepository $repository = null,
        ?UserRepository $userRepository = null,
    ): McpTokenAuthenticator {
        $limiter = static fn(string $id): RateLimiterFactory => new RateLimiterFactory(
            ['id' => $id, 'policy' => 'fixed_window', 'limit' => 100, 'interval' => '1 minute'],
            new InMemoryStorage(),
        );

        return new McpTokenAuthenticator(
            new McpTokenVerifier($repository ?? new InMemoryMcpTokenRepository(), new MockClock('2026-11-28')),
            $accessTokenVerifiers,
            $userRepository ?? $this->createStub(UserRepository::class),
            $limiter('requests'),
            $limiter('failed'),
        );
    }
}

final class RecordingAccessTokenVerifier implements AccessTokenVerifier
{
    /** @var list<array{string, string}> */
    public array $calls = [];

    public function __construct(private ?UuidInterface $answer)
    {
    }

    public function verify(string $token, string $resource): ?UuidInterface
    {
        $this->calls[] = [$token, $resource];

        return $this->answer;
    }
}
