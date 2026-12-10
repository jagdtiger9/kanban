<?php

declare(strict_types=1);

namespace App\Tests\Integration\Board\Infrastructure;

use App\Board\Domain\Entity\Column;
use App\Board\Domain\Enum\ColumnKind;
use App\Board\Domain\Repository\ColumnRepository;
use App\Tests\Integration\DatabaseTestCase;
use Ramsey\Uuid\Uuid;

final class DoctrineColumnRepositoryTest extends DatabaseTestCase
{
    private ColumnRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = $this->repo(ColumnRepository::class);
    }

    public function testFindByBoardOrdersByPosition(): void
    {
        $boardId = Uuid::uuid4();
        $c2 = Column::create(Uuid::uuid4(), $boardId, 'Third', 2);
        $c0 = Column::create(Uuid::uuid4(), $boardId, 'First', 0);
        $c1 = Column::create(Uuid::uuid4(), $boardId, 'Second', 1);
        foreach ([$c2, $c0, $c1] as $column) {
            $this->repo->save($column);
        }
        $this->em()->flush();
        $this->em()->clear();

        $columns = $this->repo->findByBoard($boardId);

        self::assertSame(['First', 'Second', 'Third'], array_map(
            static fn(Column $c): string => $c->name(),
            $columns,
        ));
    }

    public function testFindByBoardsGroupsByBoardAndOrdersByPosition(): void
    {
        $boardA = Uuid::uuid4();
        $boardB = Uuid::uuid4();
        $a2 = Column::create(Uuid::uuid4(), $boardA, 'A second', 2);
        $a0 = Column::create(Uuid::uuid4(), $boardA, 'A first', 0);
        $b0 = Column::create(Uuid::uuid4(), $boardB, 'B first', 0);
        foreach ([$a2, $a0, $b0] as $column) {
            $this->repo->save($column);
        }
        $this->em()->flush();
        $this->em()->clear();

        $grouped = $this->repo->findByBoards([$boardA, $boardB]);

        self::assertSame(['A first', 'A second'], array_map(
            static fn(Column $c): string => $c->name(),
            $grouped[(string) $boardA],
        ));
        self::assertSame(['B first'], array_map(
            static fn(Column $c): string => $c->name(),
            $grouped[(string) $boardB],
        ));
        self::assertSame([], $this->repo->findByBoards([]));
    }

    public function testKindRoundTrip(): void
    {
        $boardId = Uuid::uuid4();
        $sticker = Column::create(Uuid::uuid4(), $boardId, 'Stickers', 0, ColumnKind::Sticker);
        $task = Column::create(Uuid::uuid4(), $boardId, 'Tasks', 1);
        $this->repo->save($sticker);
        $this->repo->save($task);
        $this->em()->flush();
        $this->em()->clear();

        self::assertSame(ColumnKind::Sticker, $this->repo->findById($sticker->id())?->kind());
        self::assertSame(ColumnKind::Task, $this->repo->findById($task->id())?->kind());
    }

    public function testRemove(): void
    {
        $column = Column::create(Uuid::uuid4(), Uuid::uuid4(), 'Doomed', 0);
        $this->repo->save($column);
        $this->em()->flush();
        $this->em()->clear();

        $loaded = $this->repo->findById($column->id());
        $this->repo->remove($loaded);
        $this->em()->flush();
        $this->em()->clear();

        self::assertNull($this->repo->findById($column->id()));
    }
}
