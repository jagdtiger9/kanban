<?php

declare(strict_types=1);

namespace App\Tests\Unit\Board\Domain\Entity;

use App\Board\Domain\Entity\ColumnDailySetting;
use App\Board\Domain\Enum\DailyTasksMode;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class ColumnDailySettingTest extends TestCase
{
    public function testCreateSetsFields(): void
    {
        $userId = Uuid::uuid4();
        $columnId = Uuid::uuid4();

        $setting = ColumnDailySetting::create(Uuid::uuid4(), $userId, $columnId, DailyTasksMode::All);

        self::assertSame($userId->toString(), $setting->userId()->toString());
        self::assertSame($columnId->toString(), $setting->columnId()->toString());
        self::assertSame(DailyTasksMode::All, $setting->mode());
    }

    public function testChangeModeUpdatesMode(): void
    {
        $setting = ColumnDailySetting::create(Uuid::uuid4(), Uuid::uuid4(), Uuid::uuid4(), DailyTasksMode::All);

        $setting->changeMode(DailyTasksMode::Assigned);

        self::assertSame(DailyTasksMode::Assigned, $setting->mode());
    }
}
