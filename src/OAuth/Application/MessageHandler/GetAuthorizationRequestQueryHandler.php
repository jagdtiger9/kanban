<?php

declare(strict_types=1);

namespace App\OAuth\Application\MessageHandler;

use App\OAuth\Application\Message\Query\GetAuthorizationRequestQuery;
use App\OAuth\Application\Port\AccountEmails;
use App\OAuth\Application\Service\AuthorizationRequestValidator;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class GetAuthorizationRequestQueryHandler
{
    public function __construct(
        private AuthorizationRequestValidator $validator,
        private AccountEmails $accountEmails,
    ) {
    }

    /**
     * The account comes from the session, not from the page: the screen shows who will really
     * be connected, and "Allow" sends the accountId back to prove it was this account.
     *
     * @return array{clientName: string, redirectHost: string, accountId: string, accountEmail: string}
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
            'accountId' => $query->actorId,
            'accountEmail' => $this->accountEmails->emailOf(Uuid::fromString($query->actorId)) ?? '',
        ];
    }
}
