<?php

declare(strict_types=1);

namespace App\Tests\Integration\Daily;

use App\Board\Domain\Entity\Board;
use App\Board\Domain\Entity\Card;
use App\Board\Domain\Entity\CardOccurrence;
use App\Board\Domain\Entity\Column;
use App\Board\Domain\Entity\ColumnDailySetting;
use App\Board\Domain\Enum\ColumnKind;
use App\Board\Domain\Enum\DailyTasksMode;
use App\Board\Domain\Repository\BoardRepository;
use App\Board\Domain\Repository\CardOccurrenceRepository;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\ColumnDailySettingRepository;
use App\Board\Domain\Repository\ColumnRepository;
use App\Board\Domain\ValueObject\RecurrenceRule;
use App\Project\Domain\Entity\Project;
use App\Project\Domain\Entity\ProjectMember;
use App\Project\Domain\Enum\MemberRole;
use App\Project\Domain\Repository\ProjectMemberRepository;
use App\Project\Domain\Repository\ProjectRepository;
use App\Shared\Infrastructure\Security\SecurityUser;
use App\Tests\Integration\DatabaseTestCase;
use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;
use App\UserEvent\Domain\Entity\UserEvent;
use App\UserEvent\Domain\Enum\UserEventType;
use App\UserEvent\Domain\Repository\UserEventRepository;
use Ramsey\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class DailyControllerTest extends DatabaseTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->prepareDatabase();
    }

    public function testReturnsAggregatedDailyGroups(): void
    {
        $fx = $this->seed();

        $this->client->loginUser(SecurityUser::fromUser($fx['actor']));
        $this->client->request('GET', '/api/daily', [], [], ['HTTP_ACCEPT' => 'application/json']);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $today = (new \DateTimeImmutable())->format('Y-m-d');

        self::assertSame($today, $payload['date']);

        self::assertCount(1, $payload['events']);
        self::assertSame('All card', $payload['events'][0]['cardTitle']);
        self::assertSame('Daily project', $payload['events'][0]['projectName']);
        self::assertNull($payload['events'][0]['seenAt']);

        self::assertSame(
            [(string) $fx['allCard']->id(), (string) $fx['executorCard']->id(), (string) $fx['assigneeCard']->id()],
            array_column($payload['tasks'], 'cardId'),
        );
        self::assertSame((string) $fx['project']->id(), $payload['tasks'][0]['projectId']);
        self::assertSame('Daily project', $payload['tasks'][0]['projectName']);
        self::assertSame((string) $fx['todo']->id(), $payload['tasks'][0]['columnId']);
        self::assertSame('To Do', $payload['tasks'][0]['columnName']);
        self::assertSame('2026-12-05', $payload['tasks'][0]['dueDate']);
        self::assertSame((string) $fx['actor']->id(), $payload['tasks'][1]['executorId']);
        self::assertSame([(string) $fx['actor']->id()], $payload['tasks'][2]['assigneeIds']);

        self::assertCount(1, $payload['recurrentTasks']);
        self::assertSame((string) $fx['pendingRec']->id(), $payload['recurrentTasks'][0]['cardId']);
        self::assertSame($today, $payload['recurrentTasks'][0]['occurrencePeriod']);
        self::assertSame('pending', $payload['recurrentTasks'][0]['occurrenceState']);
        self::assertSame('00:00', $payload['recurrentTasks'][0]['occurrenceTime']);

        self::assertSame([(string) $fx['sticker']->id()], array_column($payload['stickers'], 'cardId'));
    }

    public function testColumnFlagsArePerUser(): void
    {
        $fx = $this->seed();

        $this->client->loginUser(SecurityUser::fromUser($fx['other']));
        $this->client->request('GET', '/api/daily', [], [], ['HTTP_ACCEPT' => 'application/json']);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame([], $payload['tasks']);
        self::assertSame([], $payload['events']);
        self::assertCount(1, $payload['recurrentTasks']);
        self::assertCount(1, $payload['stickers']);
    }

    /**
     * @return array{actor: User, other: User, project: Project, todo: Column, allCard: Card, executorCard: Card, assigneeCard: Card, pendingRec: Card, sticker: Card}
     */
    private function seed(): array
    {
        $actor = User::create(Uuid::uuid4(), 'actor@daily.test', 'hash', 'Actor');
        $other = User::create(Uuid::uuid4(), 'other@daily.test', 'hash', 'Other');
        $users = $this->repo(UserRepository::class);
        $users->save($actor);
        $users->save($other);

        $project = Project::create(Uuid::uuid4(), 'Daily project');
        $archivedProject = Project::create(Uuid::uuid4(), 'Archived project');
        $archivedProject->archive($actor->id());
        $projects = $this->repo(ProjectRepository::class);
        $projects->save($project);
        $projects->save($archivedProject);

        $members = $this->repo(ProjectMemberRepository::class);
        $members->save(ProjectMember::create(Uuid::uuid4(), $project->id(), $actor->id(), MemberRole::Member));
        $members->save(ProjectMember::create(Uuid::uuid4(), $project->id(), $other->id(), MemberRole::Member));
        $members->save(ProjectMember::create(Uuid::uuid4(), $archivedProject->id(), $actor->id(), MemberRole::Member));

        $board = Board::create(Uuid::uuid4(), $project->id(), 'Daily board');
        $this->repo(BoardRepository::class)->save($board);

        $todo = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);
        $assigned = Column::create(Uuid::uuid4(), $board->id(), 'Assigned', 1);
        $recurring = Column::create(Uuid::uuid4(), $board->id(), 'Recurring', 2);
        $stickerColumn = Column::create(Uuid::uuid4(), $board->id(), 'Stickers', 3, ColumnKind::Sticker);
        $columns = $this->repo(ColumnRepository::class);
        foreach ([$todo, $assigned, $recurring, $stickerColumn] as $column) {
            $columns->save($column);
        }

        $cards = $this->repo(CardRepository::class);

        $allCard = Card::create(Uuid::uuid4(), $todo->id(), $actor->id(), 'All card', '', 0);
        $allCard->changeDueDate(new \DateTimeImmutable('2026-12-05'));
        $doneCard = Card::create(Uuid::uuid4(), $todo->id(), $actor->id(), 'Completed card', '', 1);
        $doneCard->complete($actor->id());
        $archivedCard = Card::create(Uuid::uuid4(), $todo->id(), $actor->id(), 'Archived card', '', 2);
        $archivedCard->archive($actor->id());
        foreach ([$allCard, $doneCard, $archivedCard] as $card) {
            $cards->save($card);
        }

        $executorCard = Card::create(Uuid::uuid4(), $assigned->id(), $actor->id(), 'Executor card', '', 0);
        $executorCard->assignExecutor($actor);
        $assigneeCard = Card::create(Uuid::uuid4(), $assigned->id(), $actor->id(), 'Assignee card', '', 1);
        $assigneeCard->assign($actor);
        $foreignCard = Card::create(Uuid::uuid4(), $assigned->id(), $actor->id(), 'Foreign card', '', 2);
        $foreignCard->assign($other);
        foreach ([$executorCard, $assigneeCard, $foreignCard] as $card) {
            $cards->save($card);
        }

        $rule = RecurrenceRule::weekly([1, 2, 3, 4, 5, 6, 7]);
        $pendingRec = Card::create(Uuid::uuid4(), $recurring->id(), $actor->id(), 'Pending rec', '', 0);
        $pendingRec->changeRecurrence($rule);
        $doneRec = Card::create(Uuid::uuid4(), $recurring->id(), $actor->id(), 'Done rec', '', 1);
        $doneRec->changeRecurrence($rule);
        $plain = Card::create(Uuid::uuid4(), $recurring->id(), $actor->id(), 'Plain card', '', 2);
        foreach ([$pendingRec, $doneRec, $plain] as $card) {
            $cards->save($card);
        }
        $this->repo(CardOccurrenceRepository::class)->save(
            CardOccurrence::create(Uuid::uuid4(), $doneRec->id(), new \DateTimeImmutable(), $actor->id()),
        );

        $sticker = Card::create(Uuid::uuid4(), $stickerColumn->id(), $actor->id(), 'Sticker card', '', 0);
        $archivedSticker = Card::create(Uuid::uuid4(), $stickerColumn->id(), $actor->id(), 'Archived sticker', '', 1);
        $archivedSticker->archive($actor->id());
        $cards->save($sticker);
        $cards->save($archivedSticker);

        $settings = $this->repo(ColumnDailySettingRepository::class);
        $settings->save(ColumnDailySetting::create(Uuid::uuid4(), $actor->id(), $todo->id(), DailyTasksMode::All));
        $settings->save(ColumnDailySetting::create(Uuid::uuid4(), $actor->id(), $assigned->id(), DailyTasksMode::Assigned));

        // An archived project must never contribute to the aggregate.
        $archivedBoard = Board::create(Uuid::uuid4(), $archivedProject->id(), 'Archived board');
        $this->repo(BoardRepository::class)->save($archivedBoard);
        $archivedColumn = Column::create(Uuid::uuid4(), $archivedBoard->id(), 'To Do', 0);
        $columns->save($archivedColumn);
        $archivedTask = Card::create(Uuid::uuid4(), $archivedColumn->id(), $actor->id(), 'Archived project card', '', 0);
        $cards->save($archivedTask);
        $settings->save(ColumnDailySetting::create(Uuid::uuid4(), $actor->id(), $archivedColumn->id(), DailyTasksMode::All));

        $this->repo(UserEventRepository::class)->save(UserEvent::record(
            Uuid::uuid4(),
            $actor->id(),
            UserEventType::CardCreated,
            $allCard->id(),
            new \DateTimeImmutable(),
            ['projectName' => 'Daily project', 'cardTitle' => 'All card'],
            $project->id(),
            $allCard->id(),
            $actor->id(),
        ));
        $this->em()->flush();

        return [
            'actor' => $actor,
            'other' => $other,
            'project' => $project,
            'todo' => $todo,
            'allCard' => $allCard,
            'executorCard' => $executorCard,
            'assigneeCard' => $assigneeCard,
            'pendingRec' => $pendingRec,
            'sticker' => $sticker,
        ];
    }
}
