<?php

declare(strict_types=1);

namespace App\Mcp\Infrastructure\Tool;

use App\Chat\Application\Message\Command\DeleteChatMessageCommand;
use App\Chat\Application\Message\Command\EditChatMessageCommand;
use App\Chat\Application\Message\Command\PostChatMessageCommand;
use App\Chat\Application\Message\Query\GetChatMessagesQuery;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\ToolAnnotations;

/**
 * The board chat: the same commands as the chat window, with the same rights. Files are not
 * sent through MCP; a message with a file shows its name.
 */
final class ChatTools
{
    public function __construct(private McpToolRunner $runner)
    {
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'read_chat',
        description: 'Read the chat of a board: the newest messages, oldest first (author, text, the message it replies to, file name). For older ones pass before = the id of the oldest message you have. New messages across boards since a moment are also in whats_new.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    public function readChat(
        #[Schema(description: 'Project id (list_projects)', format: 'uuid')]
        string $projectId,
        #[Schema(description: 'How many messages, 1–100', minimum: 1, maximum: 100)]
        int $limit = 30,
        #[Schema(description: 'Message id: return the messages before it', format: 'uuid')]
        ?string $before = null,
    ): array {
        /** @var array{messages: list<array<string, mixed>>, hasOlder: bool} $page */
        $page = $this->runner->query(new GetChatMessagesQuery(
            $projectId,
            before: $before,
            limit: $limit,
            fromFirstUnread: false,
            actorId: $this->runner->actorId(),
        ));

        return [
            'messages' => array_map(self::message(...), $page['messages']),
            'hasOlder' => $page['hasOlder'],
            'url' => $this->runner->projectUrl($projectId) . '/chat',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'post_chat_message',
        description: 'Write a message to the chat of a board (markdown, up to 4096 characters), optionally as a reply to a message. Any board member may. If you wrote the text yourself (not dictated by the user), show it and get confirmation first.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false),
    )]
    public function postChatMessage(
        #[Schema(description: 'Project id (list_projects)', format: 'uuid')]
        string $projectId,
        #[Schema(description: 'Markdown text, up to 4096 characters')]
        string $text,
        #[Schema(description: 'Id of the message to reply to (read_chat); omit for a new message', format: 'uuid')]
        ?string $replyTo = null,
    ): array {
        /** @var array<string, mixed> $message */
        $message = $this->runner->command(new PostChatMessageCommand(
            $projectId,
            $text,
            $replyTo,
            actorId: $this->runner->actorId(),
        ));

        return ['message' => self::message($message)];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'edit_chat_message',
        description: 'Replace the text of your own chat message (ids from read_chat); it is marked as edited. Only the author may. If you wrote the new text yourself, show it and get confirmation first.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false),
    )]
    public function editChatMessage(
        #[Schema(description: 'Message id', format: 'uuid')]
        string $messageId,
        #[Schema(description: 'New markdown text, up to 4096 characters')]
        string $text,
    ): array {
        /** @var array<string, mixed> $message */
        $message = $this->runner->command(new EditChatMessageCommand($messageId, $text, $this->runner->actorId()));

        return ['message' => self::message($message)];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'delete_chat_message',
        description: 'Delete a chat message with its file. Allowed as on the site: the author, or a board admin for any message. Show the message and get confirmation first.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: true),
    )]
    public function deleteChatMessage(
        #[Schema(description: 'Message id', format: 'uuid')]
        string $messageId,
    ): array {
        $this->runner->command(new DeleteChatMessageCommand($messageId, $this->runner->actorId()));

        return ['deleted' => true, 'messageId' => $messageId];
    }

    /**
     * @param array<string, mixed> $message
     *
     * @return array<string, mixed>
     */
    public static function message(array $message): array
    {
        /** @var ?array{name: string} $file */
        $file = $message['file'];
        /** @var ?array{deleted: bool, authorName: ?string, excerpt: string} $replyTo */
        $replyTo = $message['replyTo'];

        return [
            'id' => $message['id'],
            'at' => $message['createdAt'],
            'author' => $message['authorName'] ?? 'Deleted user',
            'text' => $message['body'],
            'edited' => $message['editedAt'] !== null,
            'file' => $file['name'] ?? null,
            'replyTo' => $replyTo === null ? null : ($replyTo['deleted']
                ? 'message deleted'
                : sprintf('%s: %s', $replyTo['authorName'] ?? 'Deleted user', $replyTo['excerpt'])),
        ];
    }
}
