<?php

declare(strict_types=1);

namespace App\Tests\Integration\Board\Infrastructure;

use App\Board\Domain\Entity\Board;
use App\Board\Domain\Repository\BoardRepository;
use App\Tests\Integration\DatabaseTestCase;
use Ramsey\Uuid\Uuid;

final class DoctrineBoardRepositoryTest extends DatabaseTestCase
{
    private BoardRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = $this->repo(BoardRepository::class);
    }

    public function testSaveFindByIdAndFindByProject(): void
    {
        $projectId = Uuid::uuid4();
        $board = Board::create(Uuid::uuid4(), $projectId, 'Board');
        $this->repo->save($board);
        $this->em()->flush();
        $this->em()->clear();

        self::assertNotNull($this->repo->findById($board->id()));

        $byProject = $this->repo->findByProject($projectId);
        self::assertNotNull($byProject);
        self::assertTrue($byProject->id()->equals($board->id()));

        self::assertNull($this->repo->findByProject(Uuid::uuid4()));
    }

    public function testFindByProjectsKeysBoardsByProjectId(): void
    {
        $projectA = Uuid::uuid4();
        $projectB = Uuid::uuid4();
        $boardA = Board::create(Uuid::uuid4(), $projectA, 'A');
        $boardB = Board::create(Uuid::uuid4(), $projectB, 'B');
        $this->repo->save($boardA);
        $this->repo->save($boardB);
        $this->em()->flush();
        $this->em()->clear();

        $boards = $this->repo->findByProjects([$projectA, $projectB, Uuid::uuid4()]);

        self::assertCount(2, $boards);
        self::assertTrue($boards[(string) $projectA]->id()->equals($boardA->id()));
        self::assertTrue($boards[(string) $projectB]->id()->equals($boardB->id()));
        self::assertSame([], $this->repo->findByProjects([]));
    }
}
