<?php

declare(strict_types=1);

namespace App\Tests\Integration\Board\Infrastructure;

use App\Board\Domain\Entity\ColumnDailySetting;
use App\Board\Domain\Enum\DailyTasksMode;
use App\Board\Domain\Repository\ColumnDailySettingRepository;
use App\Tests\Integration\DatabaseTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Ramsey\Uuid\Uuid;

final class DoctrineColumnDailySettingRepositoryTest extends DatabaseTestCase
{
    private ColumnDailySettingRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = $this->repo(ColumnDailySettingRepository::class);
    }

    public function testSaveAndFindByUserAndColumnRoundtrip(): void
    {
        $userId = Uuid::uuid4();
        $columnId = Uuid::uuid4();
        $setting = ColumnDailySetting::create(Uuid::uuid4(), $userId, $columnId, DailyTasksMode::All);
        $this->repo->save($setting);
        $this->em()->flush();
        $this->em()->clear();

        $found = $this->repo->findByUserAndColumn($userId, $columnId);

        self::assertInstanceOf(ColumnDailySetting::class, $found);
        self::assertTrue($found->id()->equals($setting->id()));
        self::assertTrue($found->userId()->equals($userId));
        self::assertTrue($found->columnId()->equals($columnId));
        self::assertSame(DailyTasksMode::All, $found->mode());
    }

    public function testFindByUserReturnsOnlyThatUsersSettings(): void
    {
        $userId = Uuid::uuid4();
        $mine = ColumnDailySetting::create(Uuid::uuid4(), $userId, Uuid::uuid4(), DailyTasksMode::All);
        $other = ColumnDailySetting::create(Uuid::uuid4(), Uuid::uuid4(), Uuid::uuid4(), DailyTasksMode::Assigned);
        $this->repo->save($mine);
        $this->repo->save($other);
        $this->em()->flush();
        $this->em()->clear();

        $found = $this->repo->findByUser($userId);

        self::assertCount(1, $found);
        self::assertTrue($found[0]->id()->equals($mine->id()));
    }

    public function testChangeModeIsPersisted(): void
    {
        $userId = Uuid::uuid4();
        $columnId = Uuid::uuid4();
        $setting = ColumnDailySetting::create(Uuid::uuid4(), $userId, $columnId, DailyTasksMode::All);
        $this->repo->save($setting);
        $setting->changeMode(DailyTasksMode::Assigned);
        $this->repo->save($setting);
        $this->em()->flush();
        $this->em()->clear();

        $found = $this->repo->findByUserAndColumn($userId, $columnId);

        self::assertSame(DailyTasksMode::Assigned, $found?->mode());
    }

    public function testRemoveDeletesSetting(): void
    {
        $userId = Uuid::uuid4();
        $columnId = Uuid::uuid4();
        $setting = ColumnDailySetting::create(Uuid::uuid4(), $userId, $columnId, DailyTasksMode::All);
        $this->repo->save($setting);

        $this->repo->remove($setting);

        self::assertNull($this->repo->findByUserAndColumn($userId, $columnId));
    }

    public function testUserColumnPairIsUnique(): void
    {
        $userId = Uuid::uuid4();
        $columnId = Uuid::uuid4();
        $this->repo->save(ColumnDailySetting::create(Uuid::uuid4(), $userId, $columnId, DailyTasksMode::All));
        $this->em()->flush();

        $this->expectException(UniqueConstraintViolationException::class);

        $this->repo->save(ColumnDailySetting::create(Uuid::uuid4(), $userId, $columnId, DailyTasksMode::Assigned));
        $this->em()->flush();
    }

    public function testDeleteByUserRemovesOnlyThatUsersSettings(): void
    {
        $userId = Uuid::uuid4();
        $otherUserId = Uuid::uuid4();
        $this->repo->save(ColumnDailySetting::create(Uuid::uuid4(), $userId, Uuid::uuid4(), DailyTasksMode::All));
        $this->repo->save(ColumnDailySetting::create(Uuid::uuid4(), $userId, Uuid::uuid4(), DailyTasksMode::Assigned));
        $this->repo->save(ColumnDailySetting::create(Uuid::uuid4(), $otherUserId, Uuid::uuid4(), DailyTasksMode::All));
        $this->em()->flush();
        $this->em()->clear();

        $deleted = $this->repo->deleteByUser($userId);

        self::assertSame(2, $deleted);
        self::assertSame([], $this->repo->findByUser($userId));
        self::assertCount(1, $this->repo->findByUser($otherUserId));
    }

    public function testDeleteByUserReturnsZeroForUnknownUser(): void
    {
        self::assertSame(0, $this->repo->deleteByUser(Uuid::uuid4()));
    }
}
