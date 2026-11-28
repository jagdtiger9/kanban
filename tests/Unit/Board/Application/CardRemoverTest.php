<?php

declare(strict_types=1);

namespace App\Tests\Unit\Board\Application;

use App\Board\Application\Service\CardRemover;
use App\Board\Domain\Entity\Attachment;
use App\Board\Domain\Entity\Card;
use App\Board\Domain\Event\AttachmentRemoved;
use App\Board\Domain\Event\CardDeleted;
use App\Board\Domain\Repository\AttachmentRepository;
use App\Board\Domain\Repository\CardRepository;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class CardRemoverTest extends TestCase
{
    public function testRemoveDetachesEveryAttachmentBeforeDeletingCard(): void
    {
        $cards = $this->createMock(CardRepository::class);
        $attachments = $this->createMock(AttachmentRepository::class);
        $creatorId = Uuid::uuid4();
        $actorId = Uuid::uuid4();
        $card = Card::create(Uuid::uuid4(), Uuid::uuid4(), $creatorId, 'Card', '', 0);
        $card->releaseEvents();
        $file = Attachment::create(Uuid::uuid4(), $card->id(), null, $creatorId, 'a.txt', 'key-a', null, 'text/plain', 10);
        $commentFile = Attachment::create(Uuid::uuid4(), $card->id(), Uuid::uuid4(), $creatorId, 'b.txt', 'key-b', 'thumb-b', 'text/plain', 20);
        $file->releaseEvents();
        $commentFile->releaseEvents();
        $removed = [];
        $attachments->method('findByCard')->with($card->id())->willReturn([$file, $commentFile]);
        $attachments->method('remove')->willReturnCallback(
            static function (Attachment $attachment) use (&$removed): void {
                $removed[] = $attachment;
            }
        );
        $cards->expects(self::once())
            ->method('remove')
            ->with($card)
            ->willReturnCallback(static function () use (&$removed): void {
                self::assertCount(2, $removed);
            });

        (new CardRemover($cards, $attachments))->remove($card, $actorId);

        self::assertSame([$file, $commentFile], $removed);
        $cardEvents = $card->releaseEvents();
        self::assertCount(1, $cardEvents);
        self::assertInstanceOf(CardDeleted::class, $cardEvents[0]);
        self::assertSame($actorId->toString(), $cardEvents[0]->getActorId());
        self::assertSame($card->columnId()->toString(), $cardEvents[0]->columnId);
        $fileEvents = $file->releaseEvents();
        self::assertCount(1, $fileEvents);
        self::assertInstanceOf(AttachmentRemoved::class, $fileEvents[0]);
    }

    public function testRemoveDeletesCardWithoutAttachments(): void
    {
        $cards = $this->createMock(CardRepository::class);
        $attachments = $this->createMock(AttachmentRepository::class);
        $actorId = Uuid::uuid4();
        $card = Card::create(Uuid::uuid4(), Uuid::uuid4(), Uuid::uuid4(), 'Card', '', 0);
        $card->releaseEvents();
        $attachments->method('findByCard')->willReturn([]);
        $attachments->expects(self::never())->method('remove');
        $cards->expects(self::once())->method('remove')->with($card);

        (new CardRemover($cards, $attachments))->remove($card, $actorId);

        $events = $card->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CardDeleted::class, $events[0]);
    }
}
