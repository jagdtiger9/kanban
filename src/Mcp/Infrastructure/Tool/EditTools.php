<?php

declare(strict_types=1);

namespace App\Mcp\Infrastructure\Tool;

use App\Board\Application\Message\Command\AddChecklistItemCommand;
use App\Board\Application\Message\Command\DeleteCommentCommand;
use App\Board\Application\Message\Command\RemoveCardAttachmentCommand;
use App\Board\Application\Message\Command\RemoveChecklistItemCommand;
use App\Board\Application\Message\Command\RemoveCommentAttachmentCommand;
use App\Board\Application\Message\Command\ReorderChecklistItemCommand;
use App\Board\Application\Message\Command\SetChecklistItemDoneCommand;
use App\Board\Application\Message\Command\UpdateCommentCommand;
use App\Board\Domain\Entity\Attachment;
use App\Board\Domain\Entity\Comment;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\ToolAnnotations;

/**
 * Comments, checklist and file removal: thin wrappers over the core commands, which decide
 * the rights (by role, as on the site). MCP only offers what the core can do.
 */
final class EditTools
{
    private const string CONFIRM = 'Before calling, show the user exactly what will be removed and get their confirmation.';

    public function __construct(
        private McpToolRunner $runner,
        private CardContext $context,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'update_comment',
        description: 'Replace the text of a comment (ids from get_card). Allowed by role, as on the site: the author or a project admin. If you wrote the new text yourself, show it and get confirmation first.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false),
    )]
    public function updateComment(
        #[Schema(description: 'Comment id', format: 'uuid')]
        string $commentId,
        #[Schema(description: 'New markdown text, up to 10000 characters')]
        string $body,
    ): array {
        /** @var array{comment: Comment, attachments: list<Attachment>} $result */
        $result = $this->runner->command(new UpdateCommentCommand($commentId, $body, $this->runner->actorId()));
        $comment = $result['comment'];

        return [
            'comment' => [
                'id' => (string)$comment->id(),
                'cardId' => (string)$comment->cardId(),
                'body' => $comment->body(),
                'attachments' => array_map(McpPresenter::attachment(...), $result['attachments']),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'delete_comment',
        description: 'Delete a comment together with its files. Allowed by role, as on the site: the author or a project admin. ' . self::CONFIRM,
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true),
    )]
    public function deleteComment(
        #[Schema(description: 'Comment id', format: 'uuid')]
        string $commentId,
    ): array {
        $this->runner->command(new DeleteCommentCommand($commentId, $this->runner->actorId()));

        return ['deleted' => true, 'commentId' => $commentId];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'add_checklist_item',
        description: 'Add an item to the end of a card\'s checklist (up to 500 characters, up to 100 items per card). Item text cannot be changed later: remove and add again.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false),
    )]
    public function addChecklistItem(
        #[Schema(description: 'Card id', format: 'uuid')]
        string $cardId,
        #[Schema(description: 'Item text')]
        string $text,
    ): array {
        $this->runner->command(new AddChecklistItemCommand($cardId, $text, $this->runner->actorId()));

        return $this->checklist($cardId);
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'set_checklist_item_done',
        description: 'Tick or untick a checklist item (ids from get_card).',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true),
    )]
    public function setChecklistItemDone(
        #[Schema(description: 'Card id', format: 'uuid')]
        string $cardId,
        #[Schema(description: 'Checklist item id', format: 'uuid')]
        string $itemId,
        #[Schema(description: 'true = done, false = not done')]
        bool $done,
    ): array {
        $this->runner->command(new SetChecklistItemDoneCommand($cardId, $itemId, $done, $this->runner->actorId()));

        return $this->checklist($cardId);
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'reorder_checklist_item',
        description: 'Move a checklist item to another place in the list.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true),
    )]
    public function reorderChecklistItem(
        #[Schema(description: 'Card id', format: 'uuid')]
        string $cardId,
        #[Schema(description: 'Checklist item id', format: 'uuid')]
        string $itemId,
        #[Schema(description: 'New 0-based position in the checklist', minimum: 0)]
        int $position,
    ): array {
        $this->runner->command(new ReorderChecklistItemCommand($cardId, $itemId, $position, $this->runner->actorId()));

        return $this->checklist($cardId);
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'remove_checklist_item',
        description: 'Remove an item from a card\'s checklist. ' . self::CONFIRM,
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true),
    )]
    public function removeChecklistItem(
        #[Schema(description: 'Card id', format: 'uuid')]
        string $cardId,
        #[Schema(description: 'Checklist item id', format: 'uuid')]
        string $itemId,
    ): array {
        $this->runner->command(new RemoveChecklistItemCommand($cardId, $itemId, $this->runner->actorId()));

        return $this->checklist($cardId);
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'remove_card_attachment',
        description: 'Remove a file from the card\'s files block (ids from get_card). The description text is not changed: if the file was also linked in the text, that link stays. ' . self::CONFIRM,
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true),
    )]
    public function removeCardAttachment(
        #[Schema(description: 'Card id', format: 'uuid')]
        string $cardId,
        #[Schema(description: 'Attachment id', format: 'uuid')]
        string $attachmentId,
    ): array {
        $this->runner->command(new RemoveCardAttachmentCommand($cardId, $attachmentId, $this->runner->actorId()));

        return ['removed' => true, 'attachmentId' => $attachmentId];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'remove_comment_attachment',
        description: 'Remove a file from a comment (ids from get_card). Allowed by role, as on the site: the comment author or a project admin. The comment text is not changed. ' . self::CONFIRM,
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true),
    )]
    public function removeCommentAttachment(
        #[Schema(description: 'Comment id', format: 'uuid')]
        string $commentId,
        #[Schema(description: 'Attachment id', format: 'uuid')]
        string $attachmentId,
    ): array {
        $this->runner->command(new RemoveCommentAttachmentCommand($commentId, $attachmentId, $this->runner->actorId()));

        return ['removed' => true, 'attachmentId' => $attachmentId];
    }

    /**
     * @return array{cardId: string, checklist: list<array{id: string, text: string, done: bool}>}
     */
    private function checklist(string $cardId): array
    {
        return [
            'cardId' => $cardId,
            'checklist' => array_values($this->context->card($cardId, $this->runner->actorId())->checklist()),
        ];
    }
}
