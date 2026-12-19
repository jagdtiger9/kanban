<?php

declare(strict_types=1);

namespace App\Tests\Unit\UserEvent\Domain\Service\Rule;

use App\Project\Domain\Event\ProjectArchived;
use App\User\Domain\Event\UserDisplayNameChanged;
use App\UserEvent\Domain\Enum\UserEventType;
use App\UserEvent\Domain\Port\CoMembersProvider;
use App\UserEvent\Domain\Service\Rule\UserDisplayNameChangedRule;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class UserDisplayNameChangedRuleTest extends TestCase
{
    public function testSupportsOnlyDisplayNameChanged(): void
    {
        $rule = new UserDisplayNameChangedRule($this->createMock(CoMembersProvider::class));

        self::assertTrue($rule->supports(new UserDisplayNameChanged((string) Uuid::uuid4(), 'A', 'B')));
        self::assertFalse($rule->supports(new ProjectArchived((string) Uuid::uuid4(), (string) Uuid::uuid4())));
    }

    public function testType(): void
    {
        self::assertSame(
            UserEventType::UserDisplayNameChanged,
            (new UserDisplayNameChangedRule($this->createMock(CoMembersProvider::class)))->type(),
        );
    }

    public function testRecipientsAreUsersSharingAProject(): void
    {
        $user = Uuid::uuid4();
        $coMember = Uuid::uuid4();
        $coMembers = $this->createMock(CoMembersProvider::class);
        $coMembers->expects($this->once())->method('coMemberIds')
            ->with($this->callback(static fn($id): bool => $user->equals($id)))
            ->willReturn([$user, $coMember]);

        $recipients = (new UserDisplayNameChangedRule($coMembers))
            ->recipients(new UserDisplayNameChanged((string) $user, 'A', 'B'));

        self::assertCount(2, $recipients);
        self::assertTrue($coMember->equals($recipients[1]));
    }
}
