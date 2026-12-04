<?php

declare(strict_types=1);

namespace App\OAuth\Application\MessageHandler;

use App\OAuth\Application\Message\Command\IssueTokenCommand;
use App\OAuth\Application\Port\ProtectedResources;
use App\OAuth\Application\Service\IssuedTokens;
use App\OAuth\Application\Service\TokenResult;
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
 * Steps 7 and 9. A replayed code or refresh token is answered with a rejected TokenResult,
 * not a thrown exception: the command bus rolls the transaction back on an exception, and the
 * revocation of the leaked connection must be committed. Other errors write nothing and are
 * thrown. The code and token rows are locked, so concurrent requests are serialized and the
 * second one sees the first as a replay. See docs/plans/oauth-token-result.md.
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

    public function __invoke(IssueTokenCommand $command): TokenResult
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

    private function exchangeCode(IssueTokenCommand $command, UuidInterface $clientId, ?string $resource): TokenResult
    {
        if ($command->code === '' || $command->codeVerifier === '' || $command->redirectUri === '') {
            throw OAuthException::invalidRequest('code, code_verifier and redirect_uri are required');
        }
        $code = $this->codeRepository->findByHashForUpdate(OAuthSecret::hash($command->code));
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

            return TokenResult::rejected(OAuthException::invalidGrant('The authorization code was already used'));
        }

        $tokenId = Uuid::uuid4();
        $code->redeem($clientId, $command->redirectUri, $command->codeVerifier, $resource, $tokenId, $now);
        $this->codeRepository->save($code);

        $access = OAuthSecret::generate(OAuthSecret::ACCESS_PREFIX);
        $refresh = OAuthSecret::generateRefresh(OAuthSecret::generateRefreshFamily());
        $this->tokenRepository->save(OAuthToken::issue(
            $tokenId,
            $clientId,
            $code->userId(),
            $code->resource(),
            $access,
            $refresh,
            $now,
        ));

        return TokenResult::issued(new IssuedTokens($access, $refresh, OAuthToken::ACCESS_LIFETIME_SECONDS));
    }

    private function refresh(IssueTokenCommand $command, UuidInterface $clientId, ?string $resource): TokenResult
    {
        if ($command->refreshToken === '') {
            throw OAuthException::invalidRequest('refresh_token is required');
        }
        $refreshHash = OAuthSecret::hash($command->refreshToken);
        $family = OAuthSecret::refreshFamily($command->refreshToken);
        $token = $family === null
            // issued before refresh families existed: only the current token is known
            ? $this->tokenRepository->findByRefreshHashForUpdate($refreshHash)
            : $this->tokenRepository->findByRefreshFamilyForUpdate(OAuthSecret::hash($family));
        if ($token === null) {
            throw OAuthException::invalidGrant('Unknown refresh token');
        }
        $now = $this->clock->now();

        if (!$token->isCurrentRefreshToken($refreshHash)) {
            // RFC 9700 §4.14.2: an older refresh token of the connection came back — revoke it
            $token->revoke($now);
            $this->tokenRepository->save($token);

            return TokenResult::rejected(OAuthException::invalidGrant('The refresh token was already used'));
        }

        $access = OAuthSecret::generate(OAuthSecret::ACCESS_PREFIX);
        $refresh = OAuthSecret::generateRefresh($family ?? OAuthSecret::generateRefreshFamily());
        $token->rotate($clientId, $resource, $access, $refresh, $now);
        $this->tokenRepository->save($token);

        return TokenResult::issued(new IssuedTokens($access, $refresh, OAuthToken::ACCESS_LIFETIME_SECONDS));
    }
}
