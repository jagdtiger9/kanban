<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Application;

use App\Chat\Application\Service\ChatAccess;
use App\Chat\Application\Service\ChatFileStore;
use App\Chat\Application\Service\ChatMessageView;
use App\Chat\Domain\Entity\ChatMessage;
use App\Project\Application\Service\MembershipGuard;
use App\Project\Domain\Entity\Project;
use App\Project\Domain\Entity\ProjectMember;
use App\Project\Domain\Enum\MemberRole;
use App\Project\Domain\Repository\ProjectMemberRepository;
use App\Project\Domain\Repository\ProjectRepository;
use App\Shared\Application\Media\MediaPolicy;
use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\Clock\MockClock;

/**
 * A board with an admin (Alice) and a member (Bob), an outsider (Eve), a second board
 * nobody here is in, and in-memory chat storage.
 */
abstract class ChatFixture extends TestCase
{
    protected Project $project;
    protected Project $otherProject;
    protected User $alice;
    protected User $bob;
    protected User $eve;
    protected InMemoryChatMessageRepository $messages;
    protected InMemoryChatReadMarkRepository $marks;
    protected InMemoryChatSettingsRepository $settings;
    protected InMemoryChatBoardSettingsRepository $boardSettings;
    protected InMemoryFileStorage $storage;
    protected MockClock $clock;
    protected ChatAccess $access;
    protected ChatMessageView $view;
    protected ChatFileStore $fileStore;
    protected ProjectRepository $projectRepository;
    protected UserRepository $userRepository;

    protected function setUp(): void
    {
        $this->project = Project::create(Uuid::uuid4(), 'Kanban');
        $this->otherProject = Project::create(Uuid::uuid4(), 'Other');
        $this->alice = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $this->bob = User::create(Uuid::uuid4(), 'bob@example.com', 'hash', 'Bob');
        $this->eve = User::create(Uuid::uuid4(), 'eve@example.com', 'hash', 'Eve');
        $users = [$this->alice, $this->bob, $this->eve];
        $members = [
            ProjectMember::create(Uuid::uuid4(), $this->project->id(), $this->alice->id(), MemberRole::Admin),
            ProjectMember::create(Uuid::uuid4(), $this->project->id(), $this->bob->id(), MemberRole::Member),
        ];

        $this->projectRepository = $this->createStub(ProjectRepository::class);
        $this->projectRepository->method('findById')->willReturnCallback(
            fn(UuidInterface $id): ?Project => match (true) {
                $id->equals($this->project->id()) => $this->project,
                $id->equals($this->otherProject->id()) => $this->otherProject,
                default => null,
            },
        );
        $this->projectRepository->method('findByMember')->willReturnCallback(
            fn(UuidInterface $id): array => $id->equals($this->eve->id()) ? [] : [$this->project],
        );
        $this->projectRepository->method('findAll')->willReturnCallback(
            fn(): array => [$this->project, $this->otherProject],
        );

        $memberRepository = $this->createStub(ProjectMemberRepository::class);
        $memberRepository->method('findByProjectAndUser')->willReturnCallback(
            static function (UuidInterface $projectId, UuidInterface $userId) use ($members): ?ProjectMember {
                foreach ($members as $member) {
                    if ($member->projectId()->equals($projectId) && $member->userId()->equals($userId)) {
                        return $member;
                    }
                }

                return null;
            },
        );

        $this->userRepository = $this->createStub(UserRepository::class);
        $this->userRepository->method('findById')->willReturnCallback(
            static function (UuidInterface $id) use ($users): ?User {
                foreach ($users as $user) {
                    if ($user->id()->equals($id)) {
                        return $user;
                    }
                }

                return null;
            },
        );

        $this->messages = new InMemoryChatMessageRepository();
        $this->marks = new InMemoryChatReadMarkRepository();
        $this->settings = new InMemoryChatSettingsRepository();
        $this->boardSettings = new InMemoryChatBoardSettingsRepository();
        $this->storage = new InMemoryFileStorage();
        $this->clock = new MockClock('2026-12-30 12:00:00+00:00');
        $this->access = new ChatAccess(
            $this->projectRepository,
            new MembershipGuard($memberRepository, $this->userRepository),
        );
        $this->view = new ChatMessageView($this->messages, $this->userRepository);
        $this->fileStore = new ChatFileStore(new MediaPolicy(), $this->storage);
    }

    protected function postedBy(User $author, string $body, ?string $at = null, ?ChatMessage $replyTo = null): ChatMessage
    {
        $message = ChatMessage::post(
            Uuid::uuid4(),
            $this->project->id(),
            $author->id(),
            $body,
            $replyTo?->id(),
            null,
            new \DateTimeImmutable($at ?? $this->clock->now()->format(\DateTimeInterface::ATOM)),
        );
        $message->releaseEvents();
        $this->messages->save($message);

        return $message;
    }

    protected function projectId(): string
    {
        return $this->project->id()->toString();
    }

    protected function id(User $user): string
    {
        return $user->id()->toString();
    }
}
