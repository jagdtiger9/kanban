<?php

declare(strict_types=1);

namespace App\Board\Application\MessageHandler;

use Aljerom\SymfonyBoilerplate\CQRS\CommandBus;
use App\Board\Application\Message\Command\PinProjectBaselineCommand;
use App\Board\Application\Message\Query\GetBoardQuery;
use App\Board\Domain\Entity\Card;
use App\Board\Domain\Entity\Column;
use App\Board\Domain\Entity\Label;
use App\Board\Domain\Entity\ProjectView;
use App\Board\Domain\Repository\BoardRepository;
use App\Board\Domain\Repository\CardActivityRepository;
use App\Board\Domain\Repository\CardOccurrenceRepository;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\ColumnDailySettingRepository;
use App\Board\Domain\Repository\ColumnRepository;
use App\Board\Domain\Repository\LabelRepository;
use App\Board\Domain\Repository\ProjectViewRepository;
use App\Board\Domain\Service\OccurrenceCalculator;
use App\Project\Application\Service\MembershipGuard;
use App\Project\Domain\Exception\ProjectNotFoundException;
use App\Project\Domain\Repository\ProjectRepository;
use App\Shared\Domain\ValueObject\TimeZone;
use App\User\Domain\Repository\UserRepository;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class GetBoardQueryHandler
{
    public function __construct(
        private ProjectRepository $projectRepository,
        private BoardRepository $boardRepository,
        private ColumnRepository $columnRepository,
        private CardRepository $cardRepository,
        private LabelRepository $labelRepository,
        private ProjectViewRepository $projectViewRepository,
        private CardActivityRepository $cardActivityRepository,
        private CardOccurrenceRepository $occurrenceRepository,
        private ColumnDailySettingRepository $dailySettingRepository,
        private OccurrenceCalculator $calculator,
        private MembershipGuard $guard,
        private CommandBus $commandBus,
        private UserRepository $userRepository,
    ) {
    }

    /**
     * @return array{boardId: UuidInterface, columns: list<Column>, cards: list<Card>, labels: list<Label>, unseenCounts: array<string, int>, occurrences: array<string, array{state: string, period: string, time: string, timezone: string}>, dailySettings: array<string, string>}
     */
    public function __invoke(GetBoardQuery $query): array
    {
        $projectId = Uuid::fromString($query->projectId);
        $actorId = Uuid::fromString($query->actorId);

        $project = $this->projectRepository->findById($projectId);
        if ($project === null) {
            throw new ProjectNotFoundException('Project not found');
        }
        $this->guard->requireMember($projectId, $actorId);

        $baseline = $this->projectViewRepository->findByUserAndProject($actorId, $projectId);
        if ($baseline === null) {
            // The first board load pins the member's baseline; everything before it
            // must not show up as unseen, and counts need it before they are computed.
            // The write runs as a command: the query bus has no transaction middleware,
            // so persisting here would never reach the database.
            /** @var ProjectView $baseline */
            $baseline = $this->commandBus->dispatch(
                new PinProjectBaselineCommand($query->projectId, $query->actorId),
            );
        }

        $board = $this->boardRepository->findByProject($projectId);
        if ($board === null) {
            throw new \LogicException('Board must exist for every project');
        }

        $columns = $this->columnRepository->findByBoard($board->id());

        $cards = [];
        foreach ($columns as $column) {
            foreach ($this->cardRepository->findByColumn($column->id()) as $card) {
                if ($card->isDraft() && $card->creatorId()?->equals($actorId) !== true) {
                    continue;
                }
                if ($query->includeArchived || !$card->isArchived()) {
                    $cards[] = $card;
                }
            }
        }

        return [
            'boardId' => $board->id(),
            'columns' => $columns,
            'cards' => $cards,
            'labels' => $this->labelRepository->findByBoard($board->id()),
            'unseenCounts' => $this->cardActivityRepository->countUnseenByBoard(
                $board->id(),
                $actorId,
                $baseline->firstSeenAt(),
            ),
            'occurrences' => $this->occurrences(
                $cards,
                $project->timezone(),
                TimeZone::fromString($this->userRepository->findById($actorId)?->timezone()),
            ),
            'dailySettings' => $this->dailySettings($actorId),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function dailySettings(UuidInterface $actorId): array
    {
        $settings = [];
        foreach ($this->dailySettingRepository->findByUser($actorId) as $setting) {
            $settings[(string) $setting->columnId()] = $setting->mode()->value;
        }

        return $settings;
    }

    /**
     * @param list<Card> $cards
     *
     * @return array<string, array{state: string, period: string, time: string, timezone: string}>
     */
    private function occurrences(array $cards, ?string $projectTimezone, TimeZone $viewerTimezone): array
    {
        $completed = $this->occurrenceRepository->findCompletedPeriodsByCards(
            array_map(static fn(Card $card): UuidInterface => $card->id(), $cards),
        );
        $today = new \DateTimeImmutable();
        $occurrences = [];
        foreach ($cards as $card) {
            $rule = $card->recurrence();
            if ($rule === null) {
                continue;
            }
            $period = $this->calculator->currentPeriod($rule, $today, $projectTimezone);
            $completedPeriods = $completed[(string) $card->id()] ?? [];
            $occurrences[(string) $card->id()] = [
                'state' => $this->calculator->state($rule, $completedPeriods, $today, $projectTimezone)->value,
                'period' => $period,
                'time' => $rule->anchorTimeZone($projectTimezone)
                    ->translateTime($rule->time(), $viewerTimezone, $today->format('Y-m-d')),
                'timezone' => $viewerTimezone->name(),
            ];
        }

        return $occurrences;
    }
}
