<?php

declare(strict_types=1);

namespace App\Tests\Unit\Board\Application;

use App\Board\Application\Message\Command\DeleteCardCommand;
use App\Board\Application\MessageHandler\DeleteCardCommandHandler;
use App\Board\Application\Service\CardGuard;
use App\Board\Application\Service\CardRemover;
use App\Board\Domain\Entity\Board;
use App\Board\Domain\Entity\Card;
use App\Board\Domain\Entity\Column;
use App\Board\Domain\Enum\ColumnKind;
use App\Board\Domain\Event\CardDeleted;
use App\Board\Domain\Exception\CardForbiddenException;
use App\Board\Domain\Exception\CardNotArchivedException;
use App\Board\Domain\Exception\CardNotFoundException;
use App\Board\Domain\Repository\AttachmentRepository;
use App\Board\Domain\Repository\BoardRepository;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\ColumnRepository;
use App\Project\Application\Service\MembershipGuard;
use App\Project\Domain\Entity\Project;
use App\Project\Domain\Entity\ProjectMember;
use App\Project\Domain\Enum\MemberRole;
use App\Project\Domain\Repository\ProjectMemberRepository;
use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class DeleteCardCommandHandlerTest extends TestCase
{
    private CardRepository $cardRepository;
    private ColumnRepository $columnRepository;
    private BoardRepository $boardRepository;
    private ProjectMemberRepository $memberRepository;
    private UserRepository $userRepository;
    private AttachmentRepository $attachmentRepository;

    protected function setUp(): void
    {
        $this->cardRepository = $this->createMock(CardRepository::class);
        $this->columnRepository = $this->createMock(ColumnRepository::class);
        $this->boardRepository = $this->createMock(BoardRepository::class);
        $this->memberRepository = $this->createMock(ProjectMemberRepository::class);
        $this->userRepository = $this->createMock(UserRepository::class);
        $this->attachmentRepository = $this->createMock(AttachmentRepository::class);
    }

    private function handler(
        ?Card $card,
        ?Column $column,
        ?Board $board,
        ?ProjectMember $actorMembership,
        ?User $actorUser = null,
    ): DeleteCardCommandHandler {
        $this->cardRepository->method('findById')->willReturn($card);
        $this->columnRepository->method('findById')->willReturn($column);
        $this->boardRepository->method('findById')->willReturn($board);
        $this->memberRepository->method('findByProjectAndUser')->willReturn($actorMembership);
        $this->userRepository->method('findById')->willReturn($actorUser);
        $this->attachmentRepository->method('findByCard')->willReturn([]);

        $guard = new CardGuard(
            $this->cardRepository,
            $this->columnRepository,
            $this->boardRepository,
            new MembershipGuard($this->memberRepository, $this->userRepository),
        );

        return new DeleteCardCommandHandler(
            $guard,
            new CardRemover($this->cardRepository, $this->attachmentRepository),
        );
    }

    private function releasedDeleteEvent(Card $card): CardDeleted
    {
        $events = array_values(
            array_filter(
                $card->releaseEvents(),
                static fn(object $event): bool => $event instanceof CardDeleted,
            )
        );
        self::assertCount(1, $events);

        return $events[0];
    }

    public function testMemberDeletesStickerCardImmediately(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $column = Column::create(Uuid::uuid4(), $board->id(), 'Stickers', 0, ColumnKind::Sticker);
        $actorId = Uuid::uuid4();
        $card = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Sticker', '', 0);
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);
        $this->cardRepository->expects(self::once())->method('remove')->with($card);

        $this->handler($card, $column, $board, $member)
            ->__invoke(new DeleteCardCommand((string)$card->id(), (string)$actorId));

        self::assertSame($actorId->toString(), $this->releasedDeleteEvent($card)->getActorId());
    }

    public function testCreatorDeletesArchivedTaskCard(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $column = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);
        $actorId = Uuid::uuid4();
        $card = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'Card', '', 0);
        $card->archive($actorId);
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);
        $this->cardRepository->expects(self::once())->method('remove')->with($card);

        $this->handler($card, $column, $board, $member)
            ->__invoke(new DeleteCardCommand((string)$card->id(), (string)$actorId));

        $event = $this->releasedDeleteEvent($card);
        self::assertSame($actorId->toString(), $event->getActorId());
        self::assertSame($column->id()->toString(), $event->columnId);
    }

    public function testThrowsWhenTaskCardIsNotArchived(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $column = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);
        $actorId = Uuid::uuid4();
        $card = Card::create(Uuid::uuid4(), $column->id(), $actorId, 'Card', '', 0);
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);
        $this->cardRepository->expects(self::never())->method('remove');

        $this->expectException(CardNotArchivedException::class);

        $this->handler($card, $column, $board, $member)
            ->__invoke(new DeleteCardCommand((string)$card->id(), (string)$actorId));
    }

    public function testThrowsWhenActorIsNotCreatorOrAdmin(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $column = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);
        $card = Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Card', '', 0);
        $card->archive();
        $otherId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $otherId, MemberRole::Member);
        $this->cardRepository->expects(self::never())->method('remove');

        $this->expectException(CardForbiddenException::class);

        $this->handler($card, $column, $board, $member)
            ->__invoke(new DeleteCardCommand((string)$card->id(), (string)$otherId));
    }

    public function testThrowsWhenCardMissing(): void
    {
        $this->cardRepository->expects(self::never())->method('remove');

        $this->expectException(CardNotFoundException::class);

        $this->handler(null, null, null, null)
            ->__invoke(new DeleteCardCommand((string)Uuid::uuid4(), (string)Uuid::uuid4()));
    }
}
