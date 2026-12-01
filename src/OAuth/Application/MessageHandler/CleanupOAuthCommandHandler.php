<?php

declare(strict_types=1);

namespace App\OAuth\Application\MessageHandler;

use App\OAuth\Application\Message\Command\CleanupOAuthCommand;
use App\OAuth\Domain\Repository\AuthorizationCodeRepository;
use App\OAuth\Domain\Repository\OAuthTokenRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class CleanupOAuthCommandHandler
{
    // a used code is kept a day so a late replay is still recognised and revokes the tokens
    private const string CODE_RETENTION = '-1 day';

    public function __construct(
        private AuthorizationCodeRepository $codeRepository,
        private OAuthTokenRepository $tokenRepository,
        private ClockInterface $clock,
    ) {
    }

    /** @return array{codes: int, tokens: int} how many rows were deleted */
    public function __invoke(CleanupOAuthCommand $command): array
    {
        $now = $this->clock->now();

        return [
            'codes' => $this->codeRepository->deleteCreatedBefore($now->modify(self::CODE_RETENTION)),
            'tokens' => $this->tokenRepository->deleteInactive($now),
        ];
    }
}
