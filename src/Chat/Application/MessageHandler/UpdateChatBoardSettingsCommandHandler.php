<?php

declare(strict_types=1);

namespace App\Chat\Application\MessageHandler;

use App\Chat\Application\Message\Command\UpdateChatBoardSettingsCommand;
use App\Chat\Application\Service\ChatAccess;
use App\Chat\Domain\Entity\ChatBoardSettings;
use App\Chat\Domain\Repository\ChatBoardSettingsRepository;
use App\Chat\Domain\Repository\ChatSettingsRepository;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class UpdateChatBoardSettingsCommandHandler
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
    public function __invoke(UpdateChatBoardSettingsCommand $command): array
    {
        $projectId = Uuid::fromString($command->projectId);
        $actorId = Uuid::fromString($command->actorId);
        $this->access->requireChat($projectId, $actorId);
        $this->access->requireAdmin($projectId, $actorId);

        $max = $this->settingsRepository->get()->maxRetentionDays();
        $retentionDays = (int)$command->retentionDays;
        $settings = $this->boardSettingsRepository->findByProject($projectId);
        if ($settings === null) {
            $settings = ChatBoardSettings::create($projectId, $retentionDays, $max);
        } else {
            $settings->changeRetention($retentionDays, $max);
        }
        $this->boardSettingsRepository->save($settings);

        return ['retentionDays' => $settings->retentionDays(), 'maxRetentionDays' => $max];
    }
}
