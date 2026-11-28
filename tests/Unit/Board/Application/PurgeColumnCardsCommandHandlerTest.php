<?php

declare(strict_types=1);

namespace App\Tests\Unit\Board\Application;

use App\Board\Application\Message\Command\PurgeColumnCardsCommand;
use App\Board\Application\MessageHandler\PurgeColumnCardsCommandHandler;
use App\Board\Application\Service\CardGuard;
use App\Board\Application\Service\CardRemover;
use App\Board\Domain\Entity\Board;
use App\Board\Domain\Entity\Card;
use App\Board\Domain\Entity\Column;
use App\Board\Domain\Enum\ColumnKind;
use App\Board\Domain\Event\CardDeleted;
use App\Board\Domain\Exception\CardKindMismatchException;
use App\Board\Domain\Exception\ColumnNotFoundException;
use App\Board\Domain\Repository\AttachmentRepository;
use App\Board\Domain\Repository\BoardRepository;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\ColumnRepository;
use App\Project\Application\Service\MembershipGuard;
use App\Project\Domain\Entity\Project;
use App\Project\Domain\Entity\ProjectMember;
use App\Project\Domain\Enum\MemberRole;
use App\Project\Domain\Exception\ProjectForbiddenException;
use App\Project\Domain\Repository\ProjectMemberRepository;
use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class PurgeColumnCardsCommandHandlerTest extends TestCase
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
        ?Column $column,
        ?Board $board,
        ?ProjectMember $actorMembership,
        ?User $actorUser = null,
    ): PurgeColumnCardsCommandHandler {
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

        return new PurgeColumnCardsCommandHandler(
            $guard,
            new CardRemover($this->cardRepository, $this->attachmentRepository),
            $this->cardRepository,
        );
    }

    public function testMemberPurgesEveryCardInStickerColumn(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $column = Column::create(Uuid::uuid4(), $board->id(), 'Stickers', 0, ColumnKind::Sticker);
        $actorId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);
        $cards = [
            Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'First', '', 0),
            Card::create(Uuid::uuid4(), $column->id(), Uuid::uuid4(), 'Second', '', 1),
        ];
        $this->cardRepository->method('findByColumn')->with($column->id())->willReturn($cards);
        $removed = [];
        $this->cardRepository->method('remove')->willReturnCallback(
            static function (Card $card) use (&$removed): void {
                $removed[] = $card;
            }
        );

        $this->handler($column, $board, $member)
            ->__invoke(new PurgeColumnCardsCommand((string)$column->id(), (string)$actorId));

        self::assertSame($cards, $removed);
        foreach ($cards as $card) {
            $events = array_values(
                array_filter(
                    $card->releaseEvents(),
                    static fn(object $event): bool => $event instanceof CardDeleted,
                )
            );
            self::assertCount(1, $events);
            self::assertSame($actorId->toString(), $events[0]->getActorId());
        }
    }

    public function testThrowsForTaskColumn(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $column = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);
        $actorId = Uuid::uuid4();
        $member = ProjectMember::create(Uuid::uuid4(), $project->id(), $actorId, MemberRole::Member);
        $this->cardRepository->expects(self::never())->method('remove');

        $this->expectException(CardKindMismatchException::class);

        $this->handler($column, $board, $member)
            ->__invoke(new PurgeColumnCardsCommand((string)$column->id(), (string)$actorId));
    }

    public function testThrowsForNonMember(): void
    {
        $project = Project::create(Uuid::uuid4(), 'P');
        $board = Board::create(Uuid::uuid4(), $project->id(), 'P');
        $column = Column::create(Uuid::uuid4(), $board->id(), 'Stickers', 0, ColumnKind::Sticker);
        $this->cardRepository->expects(self::never())->method('remove');

        $this->expectException(ProjectForbiddenException::class);

        $this->handler($column, $board, null)
            ->__invoke(new PurgeColumnCardsCommand((string)$column->id(), (string)Uuid::uuid4()));
    }

    public function testThrowsWhenColumnMissing(): void
    {
        $this->cardRepository->expects(self::never())->method('remove');

        $this->expectException(ColumnNotFoundException::class);

        $this->handler(null, null, null)
            ->__invoke(new PurgeColumnCardsCommand((string)Uuid::uuid4(), (string)Uuid::uuid4()));
    }
}
