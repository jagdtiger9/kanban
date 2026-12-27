<?php

declare(strict_types=1);

namespace App\Mcp\Infrastructure\Tool;

use App\Board\Application\Message\Command\AddCardAttachmentCommand;
use App\Board\Application\Message\Command\ArchiveCardCommand;
use App\Board\Application\Message\Command\CreateCardCommand;
use App\Board\Application\Message\Command\CreateColumnCommand;
use App\Board\Application\Message\Command\CreateCommentCommand;
use App\Board\Application\Message\Command\MoveCardCommand;
use App\Board\Application\Message\Command\SetCardAssigneesCommand;
use App\Board\Application\Message\Command\SetCardDueDateCommand;
use App\Board\Application\Message\Command\SetCardLabelsCommand;
use App\Board\Application\Message\Command\UpdateCardContentCommand;
use App\Board\Domain\Entity\Attachment;
use App\Board\Domain\Entity\Card;
use App\Board\Domain\Entity\Column;
use App\Board\Domain\Entity\Comment;
use App\Board\Domain\Entity\Label;
use App\Board\Domain\Exception\ColumnNotFoundException;
use App\Board\Domain\Exception\LabelNotFoundException;
use App\Project\Domain\Exception\ProjectForbiddenException;
use App\Project\Domain\Exception\ProjectMemberNotFoundException;
use App\User\Domain\Entity\User;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\ToolAnnotations;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * One tool = one change, applied fully or not at all. Lists (labels, assignees) change one
 * item at a time, so a call never wipes values the agent did not mention. Same commands as
 * the UI: same rights, activity log and realtime refresh.
 */
final class WriteTools
{
    private const array FILE_SCHEMA = [
        'type' => 'object',
        'properties' => [
            'name' => ['type' => 'string', 'description' => 'File name with extension, e.g. photo.png'],
            'contentBase64' => ['type' => 'string', 'description' => 'File contents, base64'],
        ],
        'required' => ['name', 'contentBase64'],
    ];

    public function __construct(
        private McpToolRunner $runner,
        private CardContext $context,
        private McpFiles $files,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'create_column',
        description: 'Add a column at the end of a project board. Only a project admin may. Check get_board first: if a column with the same or a similar name exists, ask before adding another.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false),
    )]
    public function createColumn(
        #[Schema(description: 'Project id from list_projects', format: 'uuid')]
        string $projectId,
        #[Schema(description: 'Column name, up to 100 characters')]
        string $name,
        #[Schema(description: 'task (default) or sticker (a column of sticker notes)', enum: ['task', 'sticker'])]
        string $kind = 'task',
    ): array {
        try {
            /** @var Column $column */
            $column = $this->runner->command(new CreateColumnCommand($projectId, $name, $kind, $this->runner->actorId()));
        } catch (ToolCallException $e) {
            if ($e->getPrevious() instanceof ProjectForbiddenException) {
                throw new ToolCallException('Only a project admin may add columns.', previous: $e);
            }
            throw $e;
        }

        return [
            'column' => [
                'id' => (string)$column->id(),
                'name' => $column->name(),
                'kind' => $column->kind()->value,
                'position' => $column->position(),
            ],
            'url' => $this->runner->projectUrl($projectId),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'create_card',
        description: 'Create a card at the end of a column; any project member may. Column ids come from get_board. If the user did not name the project or column, ask first and propose the most fitting one (usually To Do; Done for already finished work). Check the board for an existing card with the same or a similar title first; if there is one, ask before creating another.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false),
    )]
    public function createCard(
        #[Schema(description: 'Target column id from get_board', format: 'uuid')]
        string $columnId,
        #[Schema(description: 'Card title, up to 255 characters')]
        string $title,
        #[Schema(description: 'Markdown description')]
        string $description = '',
    ): array {
        $actorId = $this->runner->actorId();
        try {
            /** @var Card $card */
            $card = $this->runner->command(new CreateCardCommand($columnId, $title, $description, $actorId));
        } catch (ToolCallException $e) {
            if ($e->getPrevious() instanceof ColumnNotFoundException) {
                throw new ToolCallException('Column not found. Take a column id from get_board.', previous: $e);
            }
            throw $e;
        }

        return $this->cardResult($card, $actorId, true);
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'rename_card',
        description: 'Change the card title. Only the card creator or a project admin may (see canEdit in get_board / get_card).',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true),
    )]
    public function renameCard(
        #[Schema(description: 'Card id', format: 'uuid')]
        string $cardId,
        #[Schema(description: 'New title, up to 255 characters')]
        string $title,
    ): array {
        $actorId = $this->runner->actorId();
        $card = $this->context->card($cardId, $actorId);
        $this->runner->command(new UpdateCardContentCommand($cardId, $title, $card->description(), $actorId));

        return $this->cardResult($this->context->card($cardId, $actorId), $actorId, false);
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'set_description',
        description: 'Replace the whole card description ("" clears it). To add text, use append_to_description. Only the card creator or a project admin may. If you wrote the text yourself, show it to the user first.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: true),
    )]
    public function setDescription(
        #[Schema(description: 'Card id', format: 'uuid')]
        string $cardId,
        #[Schema(description: 'New full markdown description')]
        string $description,
    ): array {
        $actorId = $this->runner->actorId();
        $card = $this->context->card($cardId, $actorId);
        $this->runner->command(new UpdateCardContentCommand($cardId, $card->title(), $description, $actorId));

        return $this->cardResult($this->context->card($cardId, $actorId), $actorId, true);
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'append_to_description',
        description: 'Add text to the end of the card description, keeping the existing text (separated by a blank line). Only the card creator or a project admin may.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false),
    )]
    public function appendToDescription(
        #[Schema(description: 'Card id', format: 'uuid')]
        string $cardId,
        #[Schema(description: 'Markdown text to append')]
        string $text,
    ): array {
        $actorId = $this->runner->actorId();
        $card = $this->context->card($cardId, $actorId);
        $current = rtrim($card->description());
        $description = $current === '' ? $text : $current . "\n\n" . $text;
        $this->runner->command(new UpdateCardContentCommand($cardId, $card->title(), $description, $actorId));

        return $this->cardResult($this->context->card($cardId, $actorId), $actorId, true);
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'set_due_date',
        description: 'Set the card due date (YYYY-MM-DD) or clear it with "". Any project member may. Convert relative dates ("by Friday") yourself and tell the user the date you set.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true),
    )]
    public function setDueDate(
        #[Schema(description: 'Card id', format: 'uuid')]
        string $cardId,
        #[Schema(description: 'YYYY-MM-DD, or "" to clear')]
        string $dueDate,
    ): array {
        $actorId = $this->runner->actorId();
        $this->runner->command(new SetCardDueDateCommand($cardId, $dueDate === '' ? null : $dueDate, $actorId));

        return $this->cardResult($this->context->card($cardId, $actorId), $actorId, false);
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'add_label',
        description: 'Add one existing board label to the card; other labels stay. Any project member may. Label ids come from get_board; labels are created in the web UI.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true),
    )]
    public function addLabel(
        #[Schema(description: 'Card id', format: 'uuid')]
        string $cardId,
        #[Schema(description: 'Label id from get_board', format: 'uuid')]
        string $labelId,
    ): array {
        return $this->changeLabels($cardId, self::canonicalId($labelId), true);
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'remove_label',
        description: 'Remove one label from the card; other labels stay. Any project member may.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true),
    )]
    public function removeLabel(
        #[Schema(description: 'Card id', format: 'uuid')]
        string $cardId,
        #[Schema(description: 'Label id', format: 'uuid')]
        string $labelId,
    ): array {
        return $this->changeLabels($cardId, self::canonicalId($labelId), false);
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'assign',
        description: 'Add one assignee to the card; current assignees stay. Any project member may, on any card. Only project members can be assigned (user ids from get_board). If the user did not say whom, or a name matches several members, ask.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true),
    )]
    public function assign(
        #[Schema(description: 'Card id', format: 'uuid')]
        string $cardId,
        #[Schema(description: 'Member user id from get_board', format: 'uuid')]
        string $userId,
    ): array {
        return $this->changeAssignees($cardId, self::canonicalId($userId), true);
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'unassign',
        description: 'Remove one assignee from the card; other assignees stay. Any project member may.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true),
    )]
    public function unassign(
        #[Schema(description: 'Card id', format: 'uuid')]
        string $cardId,
        #[Schema(description: 'User id', format: 'uuid')]
        string $userId,
    ): array {
        return $this->changeAssignees($cardId, self::canonicalId($userId), false);
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'move_card',
        description: 'Move a card to another column of the same board — this changes its status ("close / finish" = move to the done column). Any project member may move any card. Lands at the end of the column unless a position is given (0 = top). If the target column is ambiguous, ask first and propose one.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true),
    )]
    public function moveCard(
        #[Schema(description: 'Card id', format: 'uuid')]
        string $cardId,
        #[Schema(description: 'Target column id from get_board (same project)', format: 'uuid')]
        string $columnId,
        #[Schema(description: 'Zero-based position in the target column; omit for the end', minimum: 0)]
        ?int $position = null,
    ): array {
        $actorId = $this->runner->actorId();
        $card = $this->context->card($cardId, $actorId);
        try {
            // the move service clamps the index, so "very large" means "at the end"
            $this->runner->command(new MoveCardCommand($cardId, $columnId, $position ?? PHP_INT_MAX, $actorId));
        } catch (ToolCallException $e) {
            if ($e->getPrevious() instanceof ColumnNotFoundException) {
                throw new ToolCallException(
                    'Column not found on this card\'s board. ' . $this->context->columnsHint($this->context->projectId($card), $actorId),
                    previous: $e,
                );
            }
            throw $e;
        }

        return $this->cardResult($this->context->card($cardId, $actorId), $actorId, false);
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'archive_card',
        description: 'Archive a card: it disappears from the board and get_board, and stays in the board archive on the site. Only the card creator or a project admin may (see canEdit). Before archiving, show the user which card goes (title and column) and get confirmation. Several cards — list them all and confirm once. There is no delete here.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: true),
    )]
    public function archiveCard(
        #[Schema(description: 'Card id', format: 'uuid')]
        string $cardId,
    ): array {
        $actorId = $this->runner->actorId();
        $this->runner->command(new ArchiveCardCommand($cardId, $actorId));

        return $this->cardResult($this->context->card($cardId, $actorId), $actorId, false);
    }

    /**
     * @param list<array{name: string, contentBase64: string}>|null $files
     *
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'add_comment',
        description: 'Add a markdown comment to a card, optionally with up to 5 files (images, PDF, txt, csv, md, json; up to 10 MB each through MCP); any project member may comment on any card. If you wrote the text yourself (not dictated by the user), show it and get confirmation first.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false),
    )]
    public function addComment(
        #[Schema(description: 'Card id', format: 'uuid')]
        string $cardId,
        #[Schema(description: 'Markdown text, up to 10000 characters')]
        string $body,
        #[Schema(
            description: 'Files to attach to the comment; omit for none',
            items: self::FILE_SCHEMA,
            maxItems: 5,
        )]
        ?array $files = null,
    ): array {
        try {
            $uploads = array_map(fn(mixed $file): UploadedFile => $this->upload($file), $files ?? []);
            /** @var array{comment: Comment, attachments: list<Attachment>} $result */
            $result = $this->runner->command(new CreateCommentCommand(
                $cardId,
                $body,
                attachments: $uploads,
                actorId: $this->runner->actorId(),
            ));
        } finally {
            $this->files->cleanup();
        }
        $comment = $result['comment'];

        return [
            'comment' => [
                'id' => (string)$comment->id(),
                'cardId' => (string)$comment->cardId(),
                'body' => $comment->body(),
                'createdAt' => $comment->createdAt()->format(\DateTimeInterface::ATOM),
                'attachments' => array_map(McpPresenter::attachment(...), $result['attachments']),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'add_card_attachment',
        description: 'Attach one file to a card (the card\'s files block under the description, not a comment). Images, PDF, txt, csv, md, json; up to 10 MB through MCP. Any project member may. To attach a file to a comment, use add_comment with files.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false),
    )]
    public function addCardAttachment(
        #[Schema(description: 'Card id', format: 'uuid')]
        string $cardId,
        #[Schema(description: 'File name with extension, e.g. report.pdf')]
        string $name,
        #[Schema(description: 'File contents, base64')]
        string $contentBase64,
    ): array {
        try {
            /** @var Attachment $attachment */
            $attachment = $this->runner->command(new AddCardAttachmentCommand(
                $cardId,
                $this->files->upload($name, $contentBase64),
                $this->runner->actorId(),
            ));
        } finally {
            $this->files->cleanup();
        }

        return ['attachment' => McpPresenter::attachment($attachment)];
    }

    /**
     * @return array<string, mixed>
     */
    private function changeLabels(string $cardId, string $labelId, bool $add): array
    {
        $actorId = $this->runner->actorId();
        $card = $this->context->card($cardId, $actorId);
        $ids = array_map(static fn(Label $label): string => (string)$label->id(), array_values($card->labels()->toArray()));

        $has = in_array(strtolower($labelId), array_map('strtolower', $ids), true);
        if ($has === $add) {
            return $this->cardResult($card, $actorId, false) + ['note' => $add ? 'Label was already on the card.' : 'Label was not on the card.'];
        }
        $ids = $add
            ? [...$ids, $labelId]
            : array_values(array_filter($ids, static fn(string $id): bool => strcasecmp($id, $labelId) !== 0));

        try {
            $this->runner->command(new SetCardLabelsCommand($cardId, $ids, $actorId));
        } catch (ToolCallException $e) {
            if ($e->getPrevious() instanceof LabelNotFoundException) {
                throw new ToolCallException(
                    'Label not found on this board. ' . $this->context->labelsHint($this->context->projectId($card), $actorId),
                    previous: $e,
                );
            }
            throw $e;
        }

        return $this->cardResult($this->context->card($cardId, $actorId), $actorId, false);
    }

    /**
     * @return array<string, mixed>
     */
    private function changeAssignees(string $cardId, string $userId, bool $add): array
    {
        $actorId = $this->runner->actorId();
        $card = $this->context->card($cardId, $actorId);
        $ids = array_map(static fn(User $user): string => (string)$user->id(), array_values($card->assignees()->toArray()));

        $has = in_array(strtolower($userId), array_map('strtolower', $ids), true);
        if ($has === $add) {
            return $this->cardResult($card, $actorId, false) + ['note' => $add ? 'User was already assigned.' : 'User was not assigned.'];
        }
        $ids = $add
            ? [...$ids, $userId]
            : array_values(array_filter($ids, static fn(string $id): bool => strcasecmp($id, $userId) !== 0));

        try {
            $this->runner->command(new SetCardAssigneesCommand($cardId, $ids, $actorId));
        } catch (ToolCallException $e) {
            if ($e->getPrevious() instanceof ProjectMemberNotFoundException) {
                throw new ToolCallException($this->notAMemberMessage($card, $ids, $userId, $add, $actorId), previous: $e);
            }
            throw $e;
        }

        return $this->cardResult($this->context->card($cardId, $actorId), $actorId, false);
    }

    /**
     * Board checks every id in the list it gets, so the refusal may be about someone already
     * on the card — a former project member — rather than the user being assigned. MCP
     * does not unassign anyone silently: it names them so the user can fix it on the site.
     *
     * @param list<string> $ids
     */
    private function notAMemberMessage(Card $card, array $ids, string $userId, bool $add, string $actorId): string
    {
        $projectId = $this->context->projectId($card);
        $members = $this->context->memberIds($projectId, $actorId);
        $former = array_values(array_filter(
            $ids,
            static fn(string $id): bool => !in_array($id, $members, true) && !($add && $id === $userId),
        ));

        if ($former !== [] && (!$add || in_array($userId, $members, true))) {
            return sprintf(
                'A former project member is still assigned to this card: %s. Board rejects changes to the assignees until they are removed — ask the user to remove them on the site: %s',
                implode(', ', array_map(fn(string $id): string => sprintf('"%s" (%s)', $this->context->userName(Uuid::fromString($id)), $id), $former)),
                $this->runner->cardUrl($projectId, (string)$card->id()),
            );
        }

        return 'This user is not a member of the project. ' . $this->context->membersHint($projectId, $actorId);
    }

    private function upload(mixed $file): UploadedFile
    {
        if (!is_array($file) || !is_string($file['name'] ?? null) || !is_string($file['contentBase64'] ?? null)) {
            throw new ToolCallException('Each file needs a name and contentBase64.');
        }

        return $this->files->upload($file['name'], $file['contentBase64']);
    }

    /** Ids the way Board stores them (lower case), so the comparison does not depend on the agent's spelling. */
    private static function canonicalId(string $id): string
    {
        if (!Uuid::isValid($id)) {
            throw new ToolCallException(sprintf('"%s" is not a valid id. Take ids from get_board.', $id));
        }

        return Uuid::fromString($id)->toString();
    }

    /**
     * @return array<string, mixed>
     */
    private function cardResult(Card $card, string $actorId, bool $withDescription): array
    {
        return ['card' => $this->context->present($card, $actorId, $withDescription)];
    }
}
