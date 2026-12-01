<?php

declare(strict_types=1);

namespace App\OAuth\Application\MessageHandler;

use App\OAuth\Application\Message\Command\DecideAuthorizationCommand;
use App\OAuth\Application\Service\AuthorizationRequestValidator;
use App\OAuth\Domain\Entity\AuthorizationCode;
use App\OAuth\Domain\Exception\OAuthException;
use App\OAuth\Domain\Repository\AuthorizationCodeRepository;
use App\OAuth\Domain\ValueObject\OAuthSecret;
use Psr\Clock\ClockInterface;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class DecideAuthorizationCommandHandler
{
    public function __construct(
        private AuthorizationRequestValidator $validator,
        private AuthorizationCodeRepository $codeRepository,
        private ClockInterface $clock,
    ) {
    }

    /** @return string where the browser goes next: the client's redirect URI with the answer */
    public function __invoke(DecideAuthorizationCommand $command): string
    {
        if (!in_array($command->decision, [DecideAuthorizationCommand::ALLOW, DecideAuthorizationCommand::DENY], true)) {
            throw OAuthException::invalidRequest('decision must be "allow" or "deny"');
        }
        // the session switched to another account after the screen was shown
        if ($command->accountId !== $command->actorId) {
            throw OAuthException::invalidRequest('The signed-in account has changed. Open the connection again.');
        }
        $request = $this->validator->validate(
            $command->clientId,
            $command->redirectUri,
            $command->responseType,
            $command->codeChallenge,
            $command->codeChallengeMethod,
            $command->resource,
        );

        if ($command->decision === DecideAuthorizationCommand::DENY) {
            return self::withQuery($request->redirectUri, ['error' => 'access_denied', 'state' => $command->state]);
        }

        $code = OAuthSecret::generate(OAuthSecret::CODE_PREFIX);
        $this->codeRepository->save(AuthorizationCode::issue(
            $code,
            $request->client->id(),
            Uuid::fromString($command->actorId),
            $request->redirectUri,
            $request->codeChallenge,
            $request->resource,
            $this->clock->now(),
        ));

        return self::withQuery($request->redirectUri, ['code' => $code, 'state' => $command->state]);
    }

    /**
     * @param array<string, string> $params
     */
    private static function withQuery(string $uri, array $params): string
    {
        $params = array_filter($params, static fn(string $value): bool => $value !== '');

        return $uri . (str_contains($uri, '?') ? '&' : '?') . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }
}
