<?php

declare(strict_types=1);

namespace App\Chat\Application\MessageHandler;

use App\Chat\Application\Message\Query\ListRecentChatMessagesQuery;
use App\Chat\Application\Service\ChatMessageView;
use App\Chat\Domain\Repository\ChatMessageRepository;
use App\Project\Domain\Repository\ProjectRepository;
use App\Shared\Domain\Exception\AccessForbiddenException;
use App\User\Domain\Repository\UserRepository;
use Psr\Clock\ClockInterface;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class ListRecentChatMessagesQueryHandler
{
    private const string DEFAULT_PERIOD = '-1 day';
    private const int LIMIT = 200;

    public function __construct(
        private ChatMessageRepository $messageRepository,
        private ProjectRepository $projectRepository,
        private UserRepository $userRepository,
        private ChatMessageView $view,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return list<array<string, mixed>> messages, newest first, each with projectName
     */
    public function __invoke(ListRecentChatMessagesQuery $query): array
    {
        $actorId = Uuid::fromString($query->actorId);
        $actor = $this->userRepository->findById($actorId);
        if ($actor === null) {
            throw new AccessForbiddenException('Unknown user');
        }

        $projects = $actor->isGlobalAdmin()
            ? $this->projectRepository->findAll()
            : $this->projectRepository->findByMember($actorId);
        $names = [];
        foreach ($projects as $project) {
            if (!$project->isArchived()) {
                $names[$project->id()->toString()] = $project->name();
            }
        }
        if ($names === []) {
            return [];
        }

        $messages = $this->messageRepository->findSince(
            $this->since($query->since),
            array_map(static fn(string $id): \Ramsey\Uuid\UuidInterface => Uuid::fromString($id), array_keys($names)),
            self::LIMIT,
        );

        return array_map(
            static fn(array $payload): array => $payload + ['projectName' => $names[$payload['projectId']]],
            $this->view->many($messages),
        );
    }

    private function since(string $since): \DateTimeImmutable
    {
        if ($since === '') {
            return $this->clock->now()->modify(self::DEFAULT_PERIOD);
        }

        try {
            return new \DateTimeImmutable($since);
        } catch (\Exception) {
            throw new \InvalidArgumentException(sprintf('Invalid "since" date: "%s". Use ISO 8601, e.g. 2026-11-17T09:00:00+00:00.', $since));
        }
    }
}
