<?php

declare(strict_types=1);

namespace App\Board\Application\MessageHandler;

use App\Board\Application\Message\Command\SetColumnDailySettingCommand;
use App\Board\Domain\Entity\Column;
use App\Board\Domain\Entity\ColumnDailySetting;
use App\Board\Domain\Enum\ColumnKind;
use App\Board\Domain\Enum\DailyTasksMode;
use App\Board\Domain\Exception\CardKindMismatchException;
use App\Board\Domain\Exception\ColumnNotFoundException;
use App\Board\Domain\Repository\BoardRepository;
use App\Board\Domain\Repository\ColumnDailySettingRepository;
use App\Board\Domain\Repository\ColumnRepository;
use App\Project\Application\Service\MembershipGuard;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class SetColumnDailySettingCommandHandler
{
    public function __construct(
        private ColumnRepository $columnRepository,
        private BoardRepository $boardRepository,
        private ColumnDailySettingRepository $settingRepository,
        private MembershipGuard $guard,
    ) {
    }

    /**
     * @return array{columnId: string, dailyTasks: ?string}
     */
    public function __invoke(SetColumnDailySettingCommand $command): array
    {
        $column = $this->column($command->columnId);
        $board = $this->boardRepository->findById($column->boardId());
        if ($board === null) {
            throw new \LogicException('Board must exist for every column');
        }
        $actorId = Uuid::fromString($command->actorId);
        $this->guard->requireMembership($board->projectId(), $actorId);

        if ($column->kind() === ColumnKind::Sticker) {
            throw new CardKindMismatchException('Sticker columns cannot be added to daily tasks');
        }

        $mode = $command->dailyTasks === null ? null : DailyTasksMode::from($command->dailyTasks);
        $setting = $this->settingRepository->findByUserAndColumn($actorId, $column->id());

        if ($mode === null) {
            if ($setting !== null) {
                $this->settingRepository->remove($setting);
            }
        } elseif ($setting === null) {
            $this->settingRepository->save(
                ColumnDailySetting::create(
                    Uuid::uuid4(),
                    $actorId,
                    $column->id(),
                    $mode,
                )
            );
        } else {
            $setting->changeMode($mode);
            $this->settingRepository->save($setting);
        }

        return ['columnId' => (string)$column->id(), 'dailyTasks' => $mode?->value];
    }

    private function column(string $columnId): Column
    {
        $column = $this->columnRepository->findById(Uuid::fromString($columnId));
        if ($column === null) {
            throw new ColumnNotFoundException('Column not found');
        }

        return $column;
    }
}
