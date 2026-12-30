<?php

use Symfony\Component\DependencyInjection\Loader\Configurator\App;

// MCP server for CLI agents (src/Mcp, decision record docs/plans/mcp.md).
return App::config([
    'parameters' => [
        // MCP build number, plain sequence 2, 3, 4…: bump on every MCP change that ships
        'mcp.version' => '7',
    ],
    'mcp' => [
        'servers' => [
            'default' => [
                'name' => 'kanban',
                // shown to clients on connect (serverInfo) and by the mcp_version tool
                'version' => '%mcp.version%',
                'instructions' => <<<'TXT'
                    Kanban boards of the authenticated user; you act with exactly their rights.

                    Model: project → board → columns → cards. A card's column IS its status
                    (e.g. To Do / In Progress / Done); there is no separate status field.
                    "Close / finish / mark done" = move_card to the done column.

                    Reading: start with list_projects, then get_board for the ids of columns,
                    labels and members. "What's new / what changed" → whats_new (default: last
                    24 hours — say which period you report). "Anything for me / my
                    notifications" → my_notifications (only what concerns the user: assigned,
                    comments on their cards, role and project changes). Board rules (workflow
                    notes) come with get_board in project.rules — follow them before changing
                    cards on that board; get_board_rules returns them alone. Wiki articles →
                    list_wiki_articles, then get_wiki_article (read-only). Board chat (one per
                    board) → read_chat; write with post_chat_message (optionally replyTo),
                    edit_chat_message / delete_chat_message (own messages; an admin may delete
                    any). New chat messages also come in whats_new.chat. Refer to things by
                    name, not id.

                    Before changing anything, resolve every target; ask when unsure:
                    - Project, column, assignee or label not named → ask, proposing the most
                      likely choice ("Put it in To Do? Or Done, since it is finished?").
                    - A name matches several projects, cards, columns or members → ask which.
                    - A card with the same or a similar title already exists on the board (check
                      get_board before create_card) → ask before creating a duplicate.
                    - Relative dates ("by Friday") → convert to YYYY-MM-DD and state the date.
                    - Never guess ids or invent columns, labels or members — take them from
                      get_board.
                    - Several cards at once → list the planned changes and get confirmation.
                    - Text you wrote yourself (a comment, a new description) → show it first.

                    Each write tool does one change: rename_card, set_description (replaces) /
                    append_to_description (adds), set_due_date, add_label / remove_label and
                    assign / unassign (one at a time, the others stay), move_card, add_comment
                    (optionally with files), update_comment / delete_comment, add_card_attachment,
                    remove_card_attachment / remove_comment_attachment, archive_card (creator or
                    admin; hides the card from the board, it stays in the archive on the site),
                    create_column (admins only). Checklist: add_checklist_item, set_checklist_item_done,
                    reorder_checklist_item, remove_checklist_item; item text cannot be edited.
                    Editing and deleting comments and removing files follow the site's rules by
                    role. Before any archive, delete or remove, show what goes and get confirmation.

                    Files: get_card lists the files of the card and of each comment;
                    get_attachment returns one file's contents. Files travel as base64, up to
                    10 MB each; bigger ones — point the user to the card on the site.

                    Rights: any project member may create cards, move any card, set assignees,
                    labels and due dates on any card, and comment. Only the card creator or a
                    project admin may change a card's title or description — see canEdit on the
                    card. Global admins act as admins everywhere. A refusal is a real rule, not a glitch — report it, do not
                    retry or work around it.

                    Not available here: deleting cards, restoring archived cards, editing checklist
                    item text, creating projects or labels, renaming or deleting columns, managing
                    members, writing to the wiki. Say so and point the
                    user to the web UI — do not substitute another action (e.g. do not move a
                    card to Done when asked to delete it; archive_card only when archiving was
                    asked for).

                    Archived cards are hidden from get_board; do not change an archived card
                    unless the user explicitly asks. After every change, report briefly what was
                    done, with the card title and column.
                    TXT,
                // only the tools of the Mcp module, not services of third-party bundles
                'registry' => 'App\\Mcp\\',
                'http' => [
                    // under /api so web servers that already pass /api to PHP need no extra rule
                    'path' => '/api/mcp',
                    // DNS-rebinding protection only allows localhost; the server is public
                    // and every request is authenticated by the `mcp` firewall instead.
                    'allowed_hosts' => false,
                ],
            ],
        ],
    ],
    'framework' => [
        'rate_limiter' => [
            'limiters' => [
                // per token owner: one agent answer is ~5–20 HTTP calls
                'mcp_requests' => [
                    'policy' => 'sliding_window',
                    'limit' => 60,
                    'interval' => '1 minute',
                    'lock_factory' => null,
                ],
                // per client IP: bad or missing tokens
                'mcp_failed_auth' => [
                    'policy' => 'fixed_window',
                    'limit' => 10,
                    'interval' => '1 minute',
                    'lock_factory' => null,
                ],
            ],
        ],
    ],
]);
