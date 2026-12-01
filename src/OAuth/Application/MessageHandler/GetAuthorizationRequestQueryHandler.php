<?php

declare(strict_types=1);

namespace App\OAuth\Application\MessageHandler;

use App\OAuth\Application\Message\Query\GetAuthorizationRequestQuery;
use App\OAuth\Application\Service\AuthorizationRequestValidator;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class GetAuthorizationRequestQueryHandler
{
    public function __construct(private AuthorizationRequestValidator $validator)
    {
    }

    /**
     * @return array{clientName: string, redirectHost: string}
     */
    public function __invoke(GetAuthorizationRequestQuery $query): array
    {
        $request = $this->validator->validate(
            $query->clientId,
            $query->redirectUri,
            $query->responseType,
            $query->codeChallenge,
            $query->codeChallengeMethod,
            $query->resource,
        );

        return [
            'clientName' => $request->client->name(),
            // the name is self-declared; where the answer goes tells the user who really asks
            'redirectHost' => (string)parse_url($request->redirectUri, PHP_URL_HOST),
        ];
    }
}
