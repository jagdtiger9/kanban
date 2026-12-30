<?php

declare(strict_types=1);

namespace App\Chat\Application\MessageHandler;

use App\Chat\Application\Message\Query\GetChatBoardSettingsQuery;
use App\Chat\Application\Service\ChatAccess;
use App\Chat\Domain\Repository\ChatBoardSettingsRepository;
use App\Chat\Domain\Repository\ChatSettingsRepository;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class GetChatBoardSettingsQueryHandler
{
    public function __construct(
        private ChatAccess $access,
        private ChatBoardSettingsRepository $boardSettingsRepository,
        private ChatSettingsRepository $settingsRepository,
    ) {
    }

    /**
     * @return array{retentionDays: int, maxRetentionDays: int}
     */
    public function __invoke(GetChatBoardSettingsQuery $query): array
    {
        $projectId = Uuid::fromString($query->projectId);
        $this->access->requireAdmin($projectId, Uuid::fromString($query->actorId));

        $settings = $this->settingsRepository->get();

        return [
            'retentionDays' => $settings->effectiveRetentionDays($this->boardSettingsRepository->findByProject($projectId)),
            'maxRetentionDays' => $settings->maxRetentionDays(),
        ];
    }
}
