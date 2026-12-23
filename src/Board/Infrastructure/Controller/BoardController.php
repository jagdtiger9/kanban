<?php

declare(strict_types=1);

namespace App\Board\Infrastructure\Controller;

use Aljerom\SymfonyBoilerplate\CQRS\CommandBus;
use Aljerom\SymfonyBoilerplate\CQRS\QueryBus;
use App\Board\Application\Message\Command\AddChecklistItemCommand;
use App\Board\Application\Message\Command\ArchiveCardCommand;
use App\Board\Application\Message\Command\CompleteCardCommand;
use App\Board\Application\Message\Command\CreateCardCommand;
use App\Board\Application\Message\Command\CreateColumnCommand;
use App\Board\Application\Message\Command\CreateCommentCommand;
use App\Board\Application\Message\Command\CreateLabelCommand;
use App\Board\Application\Message\Command\DeleteColumnCommand;
use App\Board\Application\Message\Command\DeleteCardCommand;
use App\Board\Application\Message\Command\DeleteCommentCommand;
use App\Board\Application\Message\Command\DeleteLabelCommand;
use App\Board\Application\Message\Command\MarkCardSeenCommand;
use App\Board\Application\Message\Command\MoveCardCommand;
use App\Board\Application\Message\Command\PublishCardCommand;
use App\Board\Application\Message\Command\PurgeColumnCardsCommand;
use App\Board\Application\Message\Command\RemoveChecklistItemCommand;
use App\Board\Application\Message\Command\RenameColumnCommand;
use App\Board\Application\Message\Command\ReorderChecklistItemCommand;
use App\Board\Application\Message\Command\ReorderColumnCommand;
use App\Board\Application\Message\Command\RestoreCardCommand;
use App\Board\Application\Message\Command\SetCardAssigneesCommand;
use App\Board\Application\Message\Command\SetCardDueDateCommand;
use App\Board\Application\Message\Command\SetCardExecutorCommand;
use App\Board\Application\Message\Command\SetCardLabelsCommand;
use App\Board\Application\Message\Command\SetCardLinkedCardCommand;
use App\Board\Application\Message\Command\SetCardRecurrenceCommand;
use App\Board\Application\Message\Command\SetChecklistItemDoneCommand;
use App\Board\Application\Message\Command\SetColumnDailySettingCommand;
use App\Board\Application\Message\Command\UncompleteCardCommand;
use App\Board\Application\Message\Command\UpdateCardContentCommand;
use App\Board\Application\Message\Command\UpdateCommentCommand;
use App\Board\Application\Message\Command\UpdateLabelCommand;
use App\Board\Application\Message\Query\GetBoardQuery;
use App\Board\Application\Message\Query\GetCardQuery;
use App\Board\Domain\Entity\Attachment;
use App\Board\Domain\Entity\Card;
use App\Board\Domain\Entity\CardActivity;
use App\Board\Domain\Entity\Column;
use App\Board\Domain\Entity\Comment;
use App\Board\Domain\Entity\Label;
use App\Shared\Infrastructure\Security\SecurityUser;
use App\User\Domain\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class BoardController extends AbstractController
{
    public function __construct(
        private CommandBus $commandBus,
        private QueryBus $queryBus,
    ) {
    }

    public function get(GetBoardQuery $query, Security $security): JsonResponse
    {
        $query->actorId = $this->actorId($security);

        $result = $this->queryBus->query($query);
        $unseenCounts = $result['unseenCounts'];
        $occurrences = $result['occurrences'];

        return $this->json([
            'boardId' => (string)$result['boardId'],
            'columns' => array_map(
                fn(Column $column): array => $this->columnPayload(
                    $column,
                    $result['dailySettings'][(string)$column->id()] ?? null,
                ),
                $result['columns'],
            ),
            'cards' => array_map(
                fn(Card $card): array => $this->cardPayload($card) + [
                    'unseenCount' => $unseenCounts[(string)$card->id()] ?? 0,
                    'occurrence' => $occurrences[(string)$card->id()] ?? null,
                ],
                $result['cards'],
            ),
            'labels' => array_map(
                fn(Label $label): array => $this->labelPayload($label),
                $result['labels'],
            ),
        ]);
    }

    public function getCard(GetCardQuery $query, Security $security): JsonResponse
    {
        $query->actorId = $this->actorId($security);

        $result = $this->queryBus->query($query);

        $cardAttachments = [];
        $commentAttachments = [];
        foreach ($result['attachments'] as $attachment) {
            $commentId = $attachment->commentId();
            if ($commentId === null) {
                $cardAttachments[] = $attachment;
            } else {
                $commentAttachments[$commentId->toString()][] = $attachment;
            }
        }

        return $this->json([
            'card' => $this->cardPayload($result['card']) + ['occurrence' => $result['occurrence']],
            'linkedCard' => $result['linkedCard'] === null ? null : [
                'id' => (string)$result['linkedCard']->id(),
                'title' => $result['linkedCard']->title(),
            ],
            'attachments' => array_map(
                fn(Attachment $attachment): array => $this->attachmentPayload($attachment),
                $cardAttachments,
            ),
            'timeline' => array_map(
                fn(Comment|CardActivity $entry): array => $entry instanceof Comment
                    ? [
                        'kind' => 'comment',
                        'at' => $entry->createdAt()->format(\DateTimeInterface::ATOM),
                        'comment' => $this->commentPayload(
                            $entry,
                            $commentAttachments[$entry->id()->toString()] ?? [],
                        ),
                    ]
                    : [
                        'kind' => 'event',
                        'at' => $entry->createdAt()->format(\DateTimeInterface::ATOM),
                        'event' => $this->activityPayload($entry),
                    ],
                $result['timeline'],
            ),
        ]);
    }

    public function createColumn(CreateColumnCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json(
            $this->columnPayload($this->commandBus->dispatch($command)),
            Response::HTTP_CREATED,
        );
    }

    public function renameColumn(RenameColumnCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json($this->columnPayload($this->commandBus->dispatch($command)));
    }

    public function setColumnDailyTasks(SetColumnDailySettingCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json($this->commandBus->dispatch($command));
    }

    public function deleteColumn(DeleteColumnCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function reorderColumn(ReorderColumnCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function purgeColumnCards(PurgeColumnCardsCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function createCard(CreateCardCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json(
            $this->cardPayload($this->commandBus->dispatch($command)),
            Response::HTTP_CREATED,
        );
    }

    public function updateCard(UpdateCardContentCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json($this->cardPayload($this->commandBus->dispatch($command)));
    }

    public function archiveCard(ArchiveCardCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function restoreCard(RestoreCardCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function publishCard(PublishCardCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json($this->cardPayload($this->commandBus->dispatch($command)));
    }

    public function deleteCard(DeleteCardCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function markCardSeen(MarkCardSeenCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function moveCard(MoveCardCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function setCardLabels(SetCardLabelsCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function setCardAssignees(SetCardAssigneesCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function setCardExecutor(SetCardExecutorCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function setCardDueDate(SetCardDueDateCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function setCardLinkedCard(SetCardLinkedCardCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function setCardRecurrence(SetCardRecurrenceCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function completeCard(CompleteCardCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function uncompleteCard(UncompleteCardCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function addChecklistItem(AddChecklistItemCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json(
            $this->commandBus->dispatch($command),
            Response::HTTP_CREATED,
        );
    }

    public function setChecklistItemDone(SetChecklistItemDoneCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function removeChecklistItem(RemoveChecklistItemCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function reorderChecklistItem(ReorderChecklistItemCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function createComment(CreateCommentCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        $result = $this->commandBus->dispatch($command);

        return $this->json(
            $this->commentPayload($result['comment'], $result['attachments']),
            Response::HTTP_CREATED,
        );
    }

    public function updateComment(UpdateCommentCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        $result = $this->commandBus->dispatch($command);

        return $this->json($this->commentPayload($result['comment'], $result['attachments']));
    }

    public function deleteComment(DeleteCommentCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function createLabel(CreateLabelCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json(
            $this->labelPayload($this->commandBus->dispatch($command)),
            Response::HTTP_CREATED,
        );
    }

    public function updateLabel(UpdateLabelCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json($this->labelPayload($this->commandBus->dispatch($command)));
    }

    public function deleteLabel(DeleteLabelCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function actorId(Security $security): string
    {
        $user = $security->getUser();
        if (!$user instanceof SecurityUser) {
            throw new \LogicException('Unexpected user type');
        }

        return (string)$user->getId();
    }

    /**
     * @return array{id: string, name: string, position: int, kind: string, createdAt: string}
     */
    private function columnPayload(Column $column, ?string $dailyTasks = null): array
    {
        return [
            'id' => (string)$column->id(),
            'name' => $column->name(),
            'position' => $column->position(),
            'kind' => $column->kind()->value,
            'dailyTasks' => $dailyTasks,
            'createdAt' => $column->createdAt()->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return array{
     *     id: string,
     *     columnId: string,
     *     title: string,
     *     description: string,
     *     position: int,
     *     dueDate: ?string,
     *     creatorId: ?string,
     *     executorId: ?string,
     *     linkedCardId: ?string,
     *     recurrence: ?array{kind: string, weekdays: list<int>, monthDays: list<int>, time: string, timeMode: string},
     *     checklist: list<array{id: string, text: string, done: bool}>,
     *     createdAt: string,
     *     updatedAt: string,
     *     archived: bool,
     *     archivedAt: ?string,
     *     completedAt: ?string,
     *     draft: bool,
     *     labelIds: list<string>,
     *     assigneeIds: list<string>,
     * }
     */
    private function cardPayload(Card $card): array
    {
        return [
            'id' => (string)$card->id(),
            'columnId' => (string)$card->columnId(),
            'title' => $card->title(),
            'description' => $card->description(),
            'position' => $card->position(),
            'dueDate' => $card->dueDate()?->format('Y-m-d'),
            'creatorId' => $card->creatorId()?->toString(),
            'executorId' => $card->executorId()?->toString(),
            'linkedCardId' => $card->linkedCardId()?->toString(),
            'recurrence' => $card->recurrence()?->toArray(),
            'checklist' => $card->checklist(),
            'createdAt' => $card->createdAt()->format(\DateTimeInterface::ATOM),
            'updatedAt' => $card->updatedAt()->format(\DateTimeInterface::ATOM),
            'archived' => $card->isArchived(),
            'archivedAt' => $card->archivedAt()?->format(\DateTimeInterface::ATOM),
            'completedAt' => $card->completedAt()?->format(\DateTimeInterface::ATOM),
            'draft' => $card->isDraft(),
            'labelIds' => array_values(array_map(
                static fn(Label $label): string => (string)$label->id(),
                $card->labels()->toArray(),
            )),
            'assigneeIds' => array_values(array_map(
                static fn(User $user): string => (string)$user->id(),
                $card->assignees()->toArray(),
            )),
        ];
    }

    /**
     * @return array{id: string, name: string, color: string, createdAt: string}
     */
    private function labelPayload(Label $label): array
    {
        return [
            'id' => (string)$label->id(),
            'name' => $label->name(),
            'color' => $label->color(),
            'createdAt' => $label->createdAt()->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param list<Attachment> $attachments
     *
     * @return array{
     *     id: string,
     *     cardId: string,
     *     authorId: ?string,
     *     body: string,
     *     createdAt: string,
     *     updatedAt: string,
     *     attachments: list<array<string, mixed>>,
     * }
     */
    private function commentPayload(Comment $comment, array $attachments = []): array
    {
        return [
            'id' => (string)$comment->id(),
            'cardId' => (string)$comment->cardId(),
            'authorId' => $comment->authorId()?->toString(),
            'body' => $comment->body(),
            'createdAt' => $comment->createdAt()->format(\DateTimeInterface::ATOM),
            'updatedAt' => $comment->updatedAt()->format(\DateTimeInterface::ATOM),
            'attachments' => array_map(
                fn(Attachment $attachment): array => $this->attachmentPayload($attachment),
                $attachments,
            ),
        ];
    }

    /**
     * @return array{
     *     id: string,
     *     cardId: string,
     *     commentId: ?string,
     *     uploaderId: ?string,
     *     name: string,
     *     mimeType: string,
     *     sizeBytes: int,
     *     width: ?int,
     *     height: ?int,
     *     createdAt: string,
     * }
     */
    private function attachmentPayload(Attachment $attachment): array
    {
        return [
            'id' => (string)$attachment->id(),
            'cardId' => (string)$attachment->cardId(),
            'commentId' => $attachment->commentId() !== null ? $attachment->commentId()->toString() : null,
            'uploaderId' => $attachment->uploaderId()?->toString(),
            'name' => $attachment->originalName(),
            'mimeType' => $attachment->mimeType(),
            'sizeBytes' => $attachment->sizeBytes(),
            'width' => $attachment->width(),
            'height' => $attachment->height(),
            'createdAt' => $attachment->createdAt()->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return array{
     *     id: string,
     *     cardId: string,
     *     actorId: ?string,
     *     type: string,
     *     payload: array<string, mixed>,
     *     createdAt: string,
     * }
     */
    private function activityPayload(CardActivity $activity): array
    {
        $actorId = $activity->actorId();

        return [
            'id' => (string)$activity->id(),
            'cardId' => (string)$activity->cardId(),
            'actorId' => $actorId !== null ? (string)$actorId : null,
            'type' => $activity->type(),
            'payload' => $activity->payload(),
            'createdAt' => $activity->createdAt()->format(\DateTimeInterface::ATOM),
        ];
    }
}
