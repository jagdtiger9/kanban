<?php

declare(strict_types=1);

namespace App\Tests\Unit\Project\Application;

use App\Board\Domain\Entity\Board;
use App\Board\Domain\Entity\Column;
use App\Board\Domain\Enum\ColumnKind;
use App\Board\Domain\Repository\BoardRepository;
use App\Board\Domain\Repository\ColumnRepository;
use App\Project\Application\Message\Command\CreateProjectCommand;
use App\Project\Application\MessageHandler\CreateProjectCommandHandler;
use App\Project\Domain\Entity\Project;
use App\Project\Domain\Entity\ProjectMember;
use App\Project\Domain\Enum\MemberRole;
use App\Project\Domain\Repository\ProjectMemberRepository;
use App\Project\Domain\Repository\ProjectRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class CreateProjectCommandHandlerTest extends TestCase
{
    public function testCreatesProjectBoardColumnsAndAdminMembership(): void
    {
        $saved = ['project' => null, 'board' => null, 'columns' => [], 'member' => null];
        $handler = $this->createHandler(3, $saved);
        $actorId = Uuid::uuid4();

        $result = $handler->__invoke(new CreateProjectCommand('My Project', null, (string) $actorId));

        self::assertSame($saved['project'], $result);
        self::assertSame('My Project', $result->name());
        self::assertTrue($saved['board']->projectId()->equals($result->id()));
        self::assertSame('My Project', $saved['board']->name());
        self::assertSame(
            ['To Do', 'In Progress', 'Done'],
            array_map(static fn(Column $column): string => $column->name(), $saved['columns']),
        );
        self::assertSame(
            [0, 1, 2],
            array_map(static fn(Column $column): int => $column->position(), $saved['columns']),
        );
        self::assertSame(
            [ColumnKind::Task, ColumnKind::Task, ColumnKind::Task],
            array_map(static fn(Column $column): ColumnKind => $column->kind(), $saved['columns']),
        );
        self::assertTrue($saved['member']->projectId()->equals($result->id()));
        self::assertTrue($saved['member']->userId()->equals($actorId));
        self::assertSame(MemberRole::Admin, $saved['member']->role());
        self::assertTrue($saved['member']->isFavourite());
    }

    /** @return array<string, array{?string, list<array{name: string, kind: ColumnKind}>}> */
    public static function templateProvider(): array
    {
        return [
            'kanban' => ['kanban', [
                ['name' => 'To Do', 'kind' => ColumnKind::Task],
                ['name' => 'In Progress', 'kind' => ColumnKind::Task],
                ['name' => 'Done', 'kind' => ColumnKind::Task],
            ]],
            'todo-stickers' => ['todo-stickers', [
                ['name' => 'To-do', 'kind' => ColumnKind::Sticker],
            ]],
            'recurrent' => ['recurrent', [
                ['name' => 'To Do', 'kind' => ColumnKind::Task],
                ['name' => 'In Progress', 'kind' => ColumnKind::Task],
                ['name' => 'Done', 'kind' => ColumnKind::Task],
            ]],
        ];
    }

    /** @param list<array{name: string, kind: ColumnKind}> $expected */
    #[DataProvider('templateProvider')]
    public function testCreatesProjectWithTemplate(?string $template, array $expected): void
    {
        $saved = ['project' => null, 'board' => null, 'columns' => [], 'member' => null];
        $handler = $this->createHandler(count($expected), $saved);

        $result = $handler->__invoke(new CreateProjectCommand('My Project', $template, (string) Uuid::uuid4()));

        self::assertSame('My Project', $result->name());
        self::assertSame(
            array_column($expected, 'name'),
            array_map(static fn(Column $column): string => $column->name(), $saved['columns']),
        );
        self::assertSame(
            range(0, count($expected) - 1),
            array_map(static fn(Column $column): int => $column->position(), $saved['columns']),
        );
        self::assertSame(
            array_column($expected, 'kind'),
            array_map(static fn(Column $column): ColumnKind => $column->kind(), $saved['columns']),
        );
    }

    /**
     * @param array{project: ?Project, board: ?Board, columns: list<Column>, member: ?ProjectMember} $saved
     */
    private function createHandler(int $expectedColumnCount, array &$saved): CreateProjectCommandHandler
    {
        $projectRepository = $this->createMock(ProjectRepository::class);
        $projectRepository->expects($this->once())->method('save')
            ->with($this->callback(static function (Project $project) use (&$saved): bool {
                $saved['project'] = $project;

                return true;
            }));

        $boardRepository = $this->createMock(BoardRepository::class);
        $boardRepository->expects($this->once())->method('save')
            ->with($this->callback(static function (Board $board) use (&$saved): bool {
                $saved['board'] = $board;

                return true;
            }));

        $columnRepository = $this->createMock(ColumnRepository::class);
        $columnRepository->expects($this->exactly($expectedColumnCount))->method('save')
            ->with($this->callback(static function (Column $column) use (&$saved): bool {
                $saved['columns'][] = $column;

                return true;
            }));

        $memberRepository = $this->createMock(ProjectMemberRepository::class);
        $memberRepository->expects($this->once())->method('save')
            ->with($this->callback(static function (ProjectMember $member) use (&$saved): bool {
                $saved['member'] = $member;

                return true;
            }));

        return new CreateProjectCommandHandler(
            $projectRepository,
            $boardRepository,
            $columnRepository,
            $memberRepository,
        );
    }
}
