<?php

declare(strict_types=1);

namespace App\Board\Domain\Repository;

use App\Board\Domain\Entity\ColumnDailySetting;
use Ramsey\Uuid\UuidInterface;

interface ColumnDailySettingRepository
{
    public function save(ColumnDailySetting $setting): void;

    /**
     * @return list<ColumnDailySetting>
     */
    public function findByUser(UuidInterface $userId): array;

    public function findByUserAndColumn(UuidInterface $userId, UuidInterface $columnId): ?ColumnDailySetting;

    public function remove(ColumnDailySetting $setting): void;

    /** @return int how many settings were deleted */
    public function deleteByUser(UuidInterface $userId): int;
}
