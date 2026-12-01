<?php

declare(strict_types=1);

namespace App\OAuth\Application\MessageHandler;

use App\OAuth\Application\Message\Command\IssueTokenCommand;
use App\OAuth\Application\Port\ProtectedResources;
use App\OAuth\Application\Service\IssuedTokens;
use App\OAuth\Domain\Entity\OAuthToken;
use App\OAuth\Domain\Exception\OAuthException;
use App\OAuth\Domain\Repository\AuthorizationCodeRepository;
use App\OAuth\Domain\Repository\OAuthClientRepository;
use App\OAuth\Domain\Repository\OAuthTokenRepository;
use App\OAuth\Domain\ValueObject\OAuthSecret;
use Psr\Clock\ClockInterface;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Steps 7 and 9. A replayed code is answered with an error *returned*, not thrown: the
 * command bus rolls the transaction back on an exception, and the revocation of the
 * tokens issued by the first exchange must be committed.
 */
#[AsMessageHandler]
final class IssueTokenCommandHandler
{
    public function __construct(
        private OAuthClientRepository $clientRepository,
        private AuthorizationCodeRepository $codeRepository,
        private OAuthTokenRepository $tokenRepository,
        private ProtectedResources $resources,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(IssueTokenCommand $command): IssuedTokens|OAuthException
    {
        $client = Uuid::isValid($command->clientId)
            ? $this->clientRepository->findById(Uuid::fromString($command->clientId))
            : null;
        if ($client === null) {
            throw new OAuthException(OAuthException::INVALID_CLIENT, 'Unknown client_id');
        }
        $resource = $command->resource === '' ? null : $this->resources->resolve($command->resource);

        return match ($command->grantType) {
            IssueTokenCommand::GRANT_AUTHORIZATION_CODE => $this->exchangeCode($command, $client->id(), $resource),
            IssueTokenCommand::GRANT_REFRESH_TOKEN => $this->refresh($command, $client->id(), $resource),
            default => throw new OAuthException(
                OAuthException::UNSUPPORTED_GRANT_TYPE,
                'grant_type must be authorization_code or refresh_token',
            ),
        };
    }

    private function exchangeCode(IssueTokenCommand $command, UuidInterface $clientId, ?string $resource): IssuedTokens|OAuthException
    {
        if ($command->code === '' || $command->codeVerifier === '' || $command->redirectUri === '') {
            throw OAuthException::invalidRequest('code, code_verifier and redirect_uri are required');
        }
        $code = $this->codeRepository->findByHash(OAuthSecret::hash($command->code));
        if ($code === null) {
            throw OAuthException::invalidGrant('Unknown authorization code');
        }
        $now = $this->clock->now();

        if ($code->isUsed()) {
            // RFC 6749 §4.1.2: a replayed code revokes what the first exchange issued
            $tokenId = $code->tokenId();
            $token = $tokenId === null ? null : $this->tokenRepository->findById($tokenId);
            if ($token !== null) {
                $token->revoke($now);
                $this->tokenRepository->save($token);
            }

            return OAuthException::invalidGrant('The authorization code was already used');
        }

        $tokenId = Uuid::uuid4();
        $code->redeem($clientId, $command->redirectUri, $command->codeVerifier, $resource, $tokenId, $now);
        $this->codeRepository->save($code);

        $access = OAuthSecret::generate(OAuthSecret::ACCESS_PREFIX);
        $refresh = OAuthSecret::generate(OAuthSecret::REFRESH_PREFIX);
        $this->tokenRepository->save(OAuthToken::issue(
            $tokenId,
            $clientId,
            $code->userId(),
            $code->resource(),
            $access,
            $refresh,
            $now,
        ));

        return new IssuedTokens($access, $refresh, OAuthToken::ACCESS_LIFETIME_SECONDS);
    }

    private function refresh(IssueTokenCommand $command, UuidInterface $clientId, ?string $resource): IssuedTokens
    {
        if ($command->refreshToken === '') {
            throw OAuthException::invalidRequest('refresh_token is required');
        }
        $token = $this->tokenRepository->findByRefreshHash(OAuthSecret::hash($command->refreshToken));
        if ($token === null) {
            throw OAuthException::invalidGrant('Unknown refresh token');
        }

        $access = OAuthSecret::generate(OAuthSecret::ACCESS_PREFIX);
        $refresh = OAuthSecret::generate(OAuthSecret::REFRESH_PREFIX);
        $token->rotate($clientId, $resource, $access, $refresh, $this->clock->now());
        $this->tokenRepository->save($token);

        return new IssuedTokens($access, $refresh, OAuthToken::ACCESS_LIFETIME_SECONDS);
    }
}
