<?php

declare(strict_types=1);

namespace App\Chat\Application\MessageHandler;

use App\Chat\Application\Message\Query\GetChatSettingsQuery;
use App\Chat\Domain\Repository\ChatSettingsRepository;
use App\User\Application\Service\GlobalAdminGuard;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class GetChatSettingsQueryHandler
{
    public function __construct(
        private GlobalAdminGuard $guard,
        private ChatSettingsRepository $settingsRepository,
    ) {
    }

    /**
     * @return array{maxRetentionDays: int, maxFileMegabytes: int}
     */
    public function __invoke(GetChatSettingsQuery $query): array
    {
        $this->guard->requireGlobalAdmin(Uuid::fromString($query->actorId));
        $settings = $this->settingsRepository->get();

        return [
            'maxRetentionDays' => $settings->maxRetentionDays(),
            'maxFileMegabytes' => $settings->maxFileMegabytes(),
        ];
    }
}
