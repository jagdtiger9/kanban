<?php

declare(strict_types=1);

namespace App\Tests\Unit\Project\Domain\Entity;

use App\Project\Domain\Entity\Project;
use App\Project\Domain\Event\ProjectArchived;
use App\Project\Domain\Event\ProjectRestored;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class ProjectTest extends TestCase
{
    public function testCreateTrimsName(): void
    {
        $project = Project::create(Uuid::uuid4(), '  My Project  ');

        self::assertSame('My Project', $project->name());
        self::assertFalse($project->isArchived());
    }

    public function testCreateRejectsEmptyName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Project::create(Uuid::uuid4(), '   ');
    }

    public function testInfoStartsEmpty(): void
    {
        $project = Project::create(Uuid::uuid4(), 'My Project');

        self::assertSame('', $project->info());
    }

    public function testChangeInfoSetsAndClears(): void
    {
        $project = Project::create(Uuid::uuid4(), 'My Project');

        $project->changeInfo('# Workflow');
        self::assertSame('# Workflow', $project->info());

        $project->changeInfo('');
        self::assertSame('', $project->info());
        self::assertSame([], $project->releaseEvents());
    }

    public function testChangeInfoIsNoOpWhenUnchanged(): void
    {
        $project = Project::create(Uuid::uuid4(), 'My Project');
        $project->changeInfo('# Workflow');

        $project->changeInfo('# Workflow');

        self::assertSame('# Workflow', $project->info());
    }

    public function testTimezoneStartsNull(): void
    {
        $project = Project::create(Uuid::uuid4(), 'My Project');

        self::assertNull($project->timezone());
    }

    public function testChangeTimezoneSetsTrimsAndClears(): void
    {
        $project = Project::create(Uuid::uuid4(), 'My Project');

        $project->changeTimezone('  Europe/Paris ');
        self::assertSame('Europe/Paris', $project->timezone());
        self::assertSame([], $project->releaseEvents());

        $project->changeTimezone('   ');
        self::assertNull($project->timezone());

        $project->changeTimezone(null);
        self::assertNull($project->timezone());
    }

    public function testChangeTimezoneRejectsInvalidName(): void
    {
        $project = Project::create(Uuid::uuid4(), 'My Project');

        $this->expectException(\InvalidArgumentException::class);
        $project->changeTimezone('Not/AZone');
    }

    public function testChangeTimezoneIsNoOpWhenUnchanged(): void
    {
        $project = Project::create(Uuid::uuid4(), 'My Project');
        $project->changeTimezone('Europe/Paris');

        $project->changeTimezone('Europe/Paris');

        self::assertSame('Europe/Paris', $project->timezone());
        self::assertSame([], $project->releaseEvents());
    }

    public function testArchiveIsIdempotent(): void
    {
        $project = Project::create(Uuid::uuid4(), 'My Project');
        $actorId = Uuid::uuid4();

        $project->archive($actorId);

        $events = $project->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(ProjectArchived::class, $events[0]);
        self::assertTrue($project->isArchived());
        self::assertSame($project->id()->toString(), $events[0]->projectId);
        self::assertSame($actorId->toString(), $events[0]->actorId);

        $project->archive($actorId);
        self::assertSame([], $project->releaseEvents());
    }

    public function testRestoreRecordsNoEventWhenNotArchived(): void
    {
        $project = Project::create(Uuid::uuid4(), 'My Project');

        $project->restore(Uuid::uuid4());

        self::assertSame([], $project->releaseEvents());
    }

    public function testRestoreAfterArchive(): void
    {
        $project = Project::create(Uuid::uuid4(), 'My Project');
        $actorId = Uuid::uuid4();
        $project->archive($actorId);
        $project->releaseEvents();

        $project->restore($actorId);

        $events = $project->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(ProjectRestored::class, $events[0]);
        self::assertSame($project->id()->toString(), $events[0]->projectId);
        self::assertSame($actorId->toString(), $events[0]->actorId);
        self::assertFalse($project->isArchived());
    }
}
