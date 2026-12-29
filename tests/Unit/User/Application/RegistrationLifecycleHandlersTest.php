<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application;

use App\Project\Domain\Entity\ProjectMember;
use App\Project\Domain\Repository\ProjectMemberRepository;
use App\Project\Domain\Enum\MemberRole;
use App\User\Application\Message\Command\PurgeUnconfirmedUsersCommand;
use App\User\Application\MessageHandler\PurgeUnconfirmedUsersCommandHandler;
use App\User\Application\MessageHandler\SendWelcomeEmailHandler;
use App\User\Application\Service\RegistrationMailer;
use App\User\Domain\Entity\RegistrationSettings;
use App\User\Domain\Entity\User;
use App\User\Domain\Event\UserEmailConfirmed;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\ValueObject\EmailTemplate;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class RegistrationLifecycleHandlersTest extends TestCase
{
    public function testWelcomeLetterLinksToSignIn(): void
    {
        $mailer = $this->createMock(RegistrationMailer::class);
        $mailer->expects(self::once())
            ->method('send')
            ->with(
                self::callback(static fn(EmailTemplate $template): bool => $template->subject === 'default welcome'),
                'alice@example.com',
                'https://kanban.test/login',
                24,
            );

        (new SendWelcomeEmailHandler(
            RegistrationTestDoubles::settingsRepository(RegistrationSettings::createDefault()),
            RegistrationTestDoubles::resolver(),
            $mailer,
            RegistrationTestDoubles::links(),
        ))->onUserEmailConfirmed(new UserEmailConfirmed(Uuid::uuid4()->toString(), 'alice@example.com'));
    }

    public function testPurgesExpiredUnconfirmedUsersExceptProjectMembers(): void
    {
        $settings = RegistrationSettings::createDefault();
        $settings->update(5, 24, 30);
        $lonely = User::create(Uuid::uuid4(), 'lonely@example.com', 'hash', 'Lonely');
        $member = User::create(Uuid::uuid4(), 'member@example.com', 'hash', 'Member');

        $users = $this->createMock(UserRepository::class);
        $users->expects(self::once())
            ->method('findPurgeableUnconfirmed')
            ->with(
                self::callback(static function (\DateTimeImmutable $before): bool {
                    $expected = new \DateTimeImmutable('-30 hours');

                    return abs($before->getTimestamp() - $expected->getTimestamp()) <= 5;
                }),
                self::callback(static function (\DateTimeImmutable $now): bool {
                    return abs($now->getTimestamp() - time()) <= 5;
                }),
            )
            ->willReturn([$lonely, $member]);
        $users->expects(self::once())->method('remove')->with($lonely);

        $members = $this->createStub(ProjectMemberRepository::class);
        $members->method('findByUser')->willReturnCallback(
            fn(UuidInterface $id): array => $id->equals($member->id()) ? [ProjectMember::create(Uuid::uuid4(), Uuid::uuid4(), $id, MemberRole::Member)] : [],
        );

        $removed = (new PurgeUnconfirmedUsersCommandHandler(
            $users,
            RegistrationTestDoubles::settingsRepository($settings),
            $members,
        ))(new PurgeUnconfirmedUsersCommand());

        self::assertSame(1, $removed);
    }
}
