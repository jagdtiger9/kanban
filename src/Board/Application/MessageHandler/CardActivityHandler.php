<?php

declare(strict_types=1);

namespace App\Board\Application\MessageHandler;

use App\Board\Domain\Entity\CardActivity;
use App\Board\Domain\Event\AttachmentAdded;
use App\Board\Domain\Event\AttachmentRemoved;
use App\Board\Domain\Event\CardArchived;
use App\Board\Domain\Event\CardAssigned;
use App\Board\Domain\Event\CardChecklistChanged;
use App\Board\Domain\Event\CardCompleted;
use App\Board\Domain\Event\CardCreated;
use App\Board\Domain\Event\CardExecutorAssigned;
use App\Board\Domain\Event\CardExecutorUnassigned;
use App\Board\Domain\Event\CardFieldChanged;
use App\Board\Domain\Event\CardLabelAdded;
use App\Board\Domain\Event\CardLabelRemoved;
use App\Board\Domain\Event\CardMoved;
use App\Board\Domain\Event\CardOccurrenceCompleted;
use App\Board\Domain\Event\CardOccurrenceUncompleted;
use App\Board\Domain\Event\CardRecurrenceChanged;
use App\Board\Domain\Event\CardRestored;
use App\Board\Domain\Event\CardUnassigned;
use App\Board\Domain\Event\CardUncompleted;
use App\Board\Domain\Event\CommentCreated;
use App\Board\Domain\Event\CommentEdited;
use App\Board\Domain\Repository\CardActivityRepository;
use App\Board\Domain\Repository\CardRepository;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

final class CardActivityHandler
{
    public function __construct(
        private CardActivityRepository $activityRepository,
        private CardRepository $cardRepository,
    ) {
    }

    #[AsMessageHandler]
    public function onCardCreated(CardCreated $event): void
    {
        $this->store($event->cardId, $event->actorId, 'card_created', []);
    }

    #[AsMessageHandler]
    public function onCardFieldChanged(CardFieldChanged $event): void
    {
        $this->store($event->cardId, $event->actorId, 'card_updated', [
            'field' => $event->field,
            'oldValue' => $event->oldValue,
            'newValue' => $event->newValue,
        ]);
    }

    #[AsMessageHandler]
    public function onCardMoved(CardMoved $event): void
    {
        $this->store($event->cardId, $event->actorId, 'card_moved', [
            'fromColumnId' => $event->oldColumnId,
            'toColumnId' => $event->newColumnId,
            'oldPosition' => $event->oldPosition,
            'newPosition' => $event->newPosition,
        ]);
    }

    #[AsMessageHandler]
    public function onCardArchived(CardArchived $event): void
    {
        $this->store($event->cardId, $event->actorId, 'card_archived', []);
    }

    #[AsMessageHandler]
    public function onCardRestored(CardRestored $event): void
    {
        $this->store($event->cardId, $event->actorId, 'card_restored', []);
    }

    #[AsMessageHandler]
    public function onCardLabelAdded(CardLabelAdded $event): void
    {
        $this->store($event->cardId, $event->actorId, 'label_added', [
            'labelId' => $event->labelId,
            'labelName' => $event->labelName,
        ]);
    }

    #[AsMessageHandler]
    public function onCardLabelRemoved(CardLabelRemoved $event): void
    {
        $this->store($event->cardId, $event->actorId, 'label_removed', [
            'labelId' => $event->labelId,
            'labelName' => $event->labelName,
        ]);
    }

    #[AsMessageHandler]
    public function onCardAssigned(CardAssigned $event): void
    {
        $this->store($event->cardId, $event->actorId, 'member_assigned', [
            'userId' => $event->userId,
            'userName' => $event->userName,
        ]);
    }

    #[AsMessageHandler]
    public function onCardUnassigned(CardUnassigned $event): void
    {
        $this->store($event->cardId, $event->actorId, 'member_unassigned', [
            'userId' => $event->userId,
            'userName' => $event->userName,
        ]);
    }

    #[AsMessageHandler]
    public function onCardExecutorAssigned(CardExecutorAssigned $event): void
    {
        $this->store($event->cardId, $event->actorId, 'executor_assigned', [
            'userId' => $event->userId,
            'userName' => $event->userName,
        ]);
    }

    #[AsMessageHandler]
    public function onCardExecutorUnassigned(CardExecutorUnassigned $event): void
    {
        $this->store($event->cardId, $event->actorId, 'executor_unassigned', [
            'userId' => $event->userId,
            'userName' => $event->userName,
        ]);
    }

    #[AsMessageHandler]
    public function onCardOccurrenceCompleted(CardOccurrenceCompleted $event): void
    {
        $this->store($event->cardId, $event->actorId, 'occurrence_completed', [
            'period' => $event->period,
        ]);
    }

    #[AsMessageHandler]
    public function onCardOccurrenceUncompleted(CardOccurrenceUncompleted $event): void
    {
        $this->store($event->cardId, $event->actorId, 'occurrence_uncompleted', [
            'period' => $event->period,
        ]);
    }

    #[AsMessageHandler]
    public function onCardCompleted(CardCompleted $event): void
    {
        $this->store($event->cardId, $event->actorId, 'card_completed', []);
    }

    #[AsMessageHandler]
    public function onCardUncompleted(CardUncompleted $event): void
    {
        $this->store($event->cardId, $event->actorId, 'card_uncompleted', []);
    }

    #[AsMessageHandler]
    public function onCardRecurrenceChanged(CardRecurrenceChanged $event): void
    {
        $this->store($event->cardId, $event->actorId, 'card_recurrence_changed', [
            'oldKind' => $event->oldKind,
            'newKind' => $event->newKind,
        ]);
    }

    #[AsMessageHandler]
    public function onCardChecklistChanged(CardChecklistChanged $event): void
    {
        if ($event->action === CardChecklistChanged::ACTION_TOGGLED || $event->action === CardChecklistChanged::ACTION_REORDERED) {
            return;
        }

        $this->store($event->cardId, $event->actorId, 'checklist_item_' . $event->action, [
            'itemId' => $event->itemId,
            'itemText' => $event->itemText,
        ]);
    }

    #[AsMessageHandler]
    public function onCommentCreated(CommentCreated $event): void
    {
        $this->store($event->cardId, $event->authorId, 'comment_added', [
            'commentId' => $event->commentId,
        ]);
    }

    #[AsMessageHandler]
    public function onCommentEdited(CommentEdited $event): void
    {
        $this->store($event->cardId, $event->authorId, 'comment_edited', [
            'commentId' => $event->commentId,
        ]);
    }

    #[AsMessageHandler]
    public function onAttachmentAdded(AttachmentAdded $event): void
    {
        if ($event->commentId !== null) {
            return;
        }

        $this->store($event->cardId, $event->actorId, 'attachment_added', [
            'attachmentId' => $event->attachmentId,
            'fileName' => $event->fileName,
        ]);
    }

    #[AsMessageHandler]
    public function onAttachmentRemoved(AttachmentRemoved $event): void
    {
        $this->store($event->cardId, $event->actorId, 'attachment_removed', [
            'attachmentId' => $event->attachmentId,
            'fileName' => $event->fileName,
            'commentId' => $event->commentId,
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function store(string $cardId, ?string $actorId, string $type, array $payload): void
    {
        $cardUuid = Uuid::fromString($cardId);
        if ($this->cardRepository->findById($cardUuid) === null) {
            return;
        }

        $this->activityRepository->save(CardActivity::create(
            Uuid::uuid4(),
            $cardUuid,
            $actorId === null ? null : Uuid::fromString($actorId),
            $type,
            $payload,
        ));
    }
}
