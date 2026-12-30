<?php

declare(strict_types=1);

namespace App\Chat\Application\MessageHandler;

use App\Chat\Application\Message\Command\UpdateChatSettingsCommand;
use App\Chat\Domain\Repository\ChatSettingsRepository;
use App\User\Application\Service\GlobalAdminGuard;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class UpdateChatSettingsCommandHandler
{
    public function __construct(
        private GlobalAdminGuard $guard,
        private ChatSettingsRepository $settingsRepository,
    ) {
    }

    /**
     * Board settings above a lowered maximum are not rewritten: the purge applies the
     * smaller of the two.
     *
     * @return array{maxRetentionDays: int, maxFileMegabytes: int}
     */
    public function __invoke(UpdateChatSettingsCommand $command): array
    {
        $this->guard->requireGlobalAdmin(Uuid::fromString($command->actorId));

        $settings = $this->settingsRepository->get();
        $settings->update((int)$command->maxRetentionDays, (int)$command->maxFileMegabytes);
        $this->settingsRepository->save($settings);

        return [
            'maxRetentionDays' => $settings->maxRetentionDays(),
            'maxFileMegabytes' => $settings->maxFileMegabytes(),
        ];
    }
}
