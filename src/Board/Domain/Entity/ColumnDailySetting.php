<?php

declare(strict_types=1);

namespace App\Board\Domain\Entity;

use App\Board\Domain\Enum\DailyTasksMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

#[ORM\Entity]
#[ORM\Table(name: 'column_daily_settings')]
#[ORM\UniqueConstraint(name: 'uniq_column_daily_settings_user_column', columns: ['user_id', 'column_id'])]
final class ColumnDailySetting
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    #[ORM\Column(type: 'uuid')]
    private UuidInterface $userId;

    #[ORM\Column(type: 'uuid')]
    private UuidInterface $columnId;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: DailyTasksMode::class)]
    private DailyTasksMode $mode;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private \DateTimeImmutable $createdAt;

    private function __construct(
        UuidInterface $id,
        UuidInterface $userId,
        UuidInterface $columnId,
        DailyTasksMode $mode,
        \DateTimeImmutable $createdAt,
    ) {
        $this->id = $id;
        $this->userId = $userId;
        $this->columnId = $columnId;
        $this->mode = $mode;
        $this->createdAt = $createdAt;
    }

    public static function create(
        UuidInterface $id,
        UuidInterface $userId,
        UuidInterface $columnId,
        DailyTasksMode $mode,
    ): self {
        return new self($id, $userId, $columnId, $mode, new \DateTimeImmutable());
    }

    public function changeMode(DailyTasksMode $mode): void
    {
        $this->mode = $mode;
    }

    public function id(): UuidInterface
    {
        return $this->id;
    }

    public function userId(): UuidInterface
    {
        return $this->userId;
    }

    public function columnId(): UuidInterface
    {
        return $this->columnId;
    }

    public function mode(): DailyTasksMode
    {
        return $this->mode;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
