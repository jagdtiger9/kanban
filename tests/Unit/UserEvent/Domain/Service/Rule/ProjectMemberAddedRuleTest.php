<?php

declare(strict_types=1);

namespace App\Tests\Unit\UserEvent\Domain\Service\Rule;

use App\Project\Domain\Enum\MemberRole;
use App\Project\Domain\Event\ProjectArchived;
use App\Project\Domain\Event\ProjectMemberAdded;
use App\Project\Domain\Event\ProjectMemberRoleChanged;
use App\UserEvent\Domain\Enum\UserEventType;
use App\UserEvent\Domain\Service\Rule\ProjectMemberAddedRule;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class ProjectMemberAddedRuleTest extends TestCase
{
    public function testSupportsOnlyProjectMemberAdded(): void
    {
        $rule = new ProjectMemberAddedRule();

        self::assertTrue($rule->supports(new ProjectMemberAdded((string)Uuid::uuid4(), (string)Uuid::uuid4(), MemberRole::Member, (string)Uuid::uuid4())));
        self::assertFalse($rule->supports(new ProjectArchived((string)Uuid::uuid4(), (string)Uuid::uuid4())));
        self::assertFalse($rule->supports(new ProjectMemberRoleChanged((string)Uuid::uuid4(), (string)Uuid::uuid4(), MemberRole::Admin, (string)Uuid::uuid4())));
    }

    public function testType(): void
    {
        self::assertSame(UserEventType::ProjectMemberAdded, (new ProjectMemberAddedRule())->type());
    }

    public function testRecipientsContainAddedUser(): void
    {
        $userId = Uuid::uuid4();
        $event = new ProjectMemberAdded((string)Uuid::uuid4(), (string)$userId, MemberRole::Member, (string)Uuid::uuid4());

        $recipients = (new ProjectMemberAddedRule())->recipients($event);

        self::assertCount(1, $recipients);
        self::assertTrue($userId->equals($recipients[0]));
    }
}
