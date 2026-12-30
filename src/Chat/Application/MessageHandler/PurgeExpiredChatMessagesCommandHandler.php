<?php

declare(strict_types=1);

namespace App\Chat\Application\MessageHandler;

use App\Chat\Application\Message\Command\PurgeExpiredChatMessagesCommand;
use App\Chat\Domain\Repository\ChatBoardSettingsRepository;
use App\Chat\Domain\Repository\ChatMessageRepository;
use App\Chat\Domain\Repository\ChatSettingsRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class PurgeExpiredChatMessagesCommandHandler
{
    // per board and run: the hourly cron catches up with a large backlog
    private const int BATCH = 1000;

    public function __construct(
        private ChatMessageRepository $messageRepository,
        private ChatBoardSettingsRepository $boardSettingsRepository,
        private ChatSettingsRepository $settingsRepository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return int removed messages
     */
    public function __invoke(PurgeExpiredChatMessagesCommand $command): int
    {
        $settings = $this->settingsRepository->get();
        $now = $this->clock->now();

        $removed = 0;
        foreach ($this->messageRepository->projectIdsWithMessages() as $projectId) {
            $days = $settings->effectiveRetentionDays($this->boardSettingsRepository->findByProject($projectId));
            $before = $now->modify(sprintf('-%d days', $days));

            foreach ($this->messageRepository->findCreatedBefore($projectId, $before, self::BATCH) as $message) {
                $message->delete(null);
                $this->messageRepository->remove($message);
                ++$removed;
            }
        }

        return $removed;
    }
}
