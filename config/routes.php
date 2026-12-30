<?php

namespace Symfony\Component\Routing\Loader\Configurator;

use App\Board\Infrastructure\Controller\AttachmentController;
use App\Board\Infrastructure\Controller\BoardController;
use App\Board\Infrastructure\Controller\RealtimeController;
use App\Call\Infrastructure\Controller\CallController;
use App\Chat\Infrastructure\Controller\ChatController;
use App\Common\Infrastructure\Controller\PingController;
use App\Daily\Infrastructure\Controller\DailyController;
use App\Mcp\Infrastructure\Controller\McpTokenController;
use App\Mcp\Infrastructure\Controller\ProtectedResourceController;
use App\OAuth\Infrastructure\Controller\AuthorizationServerController;
use App\OAuth\Infrastructure\Controller\ConsentController;
use App\News\Infrastructure\Controller\NewsController;
use App\Presence\Infrastructure\Controller\OnlinePresenceController;
use App\Project\Infrastructure\Controller\ProjectController;
use App\User\Infrastructure\Controller\AuthController;
use App\User\Infrastructure\Controller\RegistrationSettingsController;
use App\User\Infrastructure\Controller\UserAvatarController;
use App\User\Infrastructure\Controller\UserColorController;
use App\User\Infrastructure\Controller\UserDisplayNameController;
use App\User\Infrastructure\Controller\UserNotificationSettingsController;
use App\User\Infrastructure\Controller\UserPreferencesController;
use App\UserEvent\Infrastructure\Controller\UserEventController;
use App\UserEvent\Infrastructure\Controller\UserRealtimeController;
use App\User\Infrastructure\Controller\UserController;
use App\Wiki\Infrastructure\Controller\WikiController;

// Explicit API routes live here (routing stays in config, not in controllers).
// routing.controllers additionally imports any controller action carrying #[Route].
$config = Routes::config([
    'controllers' => [
        'resource' => 'routing.controllers',
    ],
    'api_ping' => [
        'path' => '/api/ping',
        'controller' => [PingController::class, 'ping'],
        'methods' => ['GET'],
    ],
    'login_check' => [
        'path' => '/login_check',
        'methods' => ['GET'],
    ],
    'api_auth_login' => [
        'path' => '/api/auth/login',
        'controller' => [AuthController::class, 'login'],
        'methods' => ['POST'],
    ],
    'api_auth_register' => [
        'path' => '/api/auth/register',
        'controller' => [AuthController::class, 'register'],
        'methods' => ['POST'],
    ],
    'api_auth_confirm' => [
        'path' => '/api/auth/confirm',
        'controller' => [AuthController::class, 'confirm'],
        'methods' => ['POST'],
    ],
    'api_auth_config' => [
        'path' => '/api/auth/config',
        'controller' => [AuthController::class, 'config'],
        'methods' => ['GET'],
    ],
    'api_auth_resend_confirmation' => [
        'path' => '/api/auth/resend-confirmation',
        'controller' => [AuthController::class, 'resendConfirmation'],
        'methods' => ['POST'],
    ],
    'api_auth_forgot_password' => [
        'path' => '/api/auth/forgot-password',
        'controller' => [AuthController::class, 'forgotPassword'],
        'methods' => ['POST'],
    ],
    'api_auth_reset_password' => [
        'path' => '/api/auth/reset-password',
        'controller' => [AuthController::class, 'resetPassword'],
        'methods' => ['POST'],
    ],
    'api_auth_password' => [
        'path' => '/api/auth/password',
        'controller' => [AuthController::class, 'changePassword'],
        'methods' => ['POST'],
    ],
    'api_auth_me' => [
        'path' => '/api/auth/me',
        'controller' => [AuthController::class, 'me'],
        'methods' => ['GET'],
    ],
    // OAuth discovery for MCP (RFC 9728): public; the 401 from /api/mcp points here
    'mcp_protected_resource' => [
        'path' => '/api/mcp/oauth-protected-resource',
        'controller' => [ProtectedResourceController::class, 'metadata'],
        'methods' => ['GET'],
    ],
    'api_mcp_info' => [
        'path' => '/api/mcp/info',
        'controller' => [McpTokenController::class, 'info'],
        'methods' => ['GET'],
    ],
    'api_mcp_token' => [
        'path' => '/api/mcp/token',
        'controller' => [McpTokenController::class, 'issue'],
        'methods' => ['POST'],
    ],
    // The same resource description at the RFC 9728 address, for clients that skip the 401 header
    'mcp_protected_resource_well_known' => [
        'path' => '/.well-known/oauth-protected-resource/api/mcp',
        'controller' => [ProtectedResourceController::class, 'metadata'],
        'methods' => ['GET'],
    ],
    // OAuth authorization server (src/OAuth). /.well-known/ needs its own web-server rule;
    // the consent page /oauth/authorize is an SPA route. Clients probe both the OAuth and
    // the OpenID address, at the root and with the MCP path appended — all get the metadata.
    'oauth_metadata' => [
        'path' => '/.well-known/{document}',
        'controller' => [AuthorizationServerController::class, 'metadata'],
        'methods' => ['GET'],
        'requirements' => ['document' => 'oauth-authorization-server|openid-configuration'],
    ],
    'oauth_metadata_for_mcp' => [
        'path' => '/.well-known/{document}/api/mcp',
        'controller' => [AuthorizationServerController::class, 'metadata'],
        'methods' => ['GET'],
        'requirements' => ['document' => 'oauth-authorization-server|openid-configuration'],
        'defaults' => ['issuerPath' => '/api/mcp'],
    ],
    'api_oauth_register' => [
        'path' => '/api/oauth/register',
        'controller' => [AuthorizationServerController::class, 'register'],
        'methods' => ['POST'],
    ],
    'api_oauth_token' => [
        'path' => '/api/oauth/token',
        'controller' => [AuthorizationServerController::class, 'token'],
        'methods' => ['POST'],
    ],
    'api_oauth_authorize_show' => [
        'path' => '/api/oauth/authorize',
        'controller' => [ConsentController::class, 'show'],
        'methods' => ['GET'],
    ],
    'api_oauth_authorize' => [
        'path' => '/api/oauth/authorize',
        'controller' => [ConsentController::class, 'decide'],
        'methods' => ['POST'],
    ],
    'api_oauth_connections' => [
        'path' => '/api/oauth/connections',
        'controller' => [ConsentController::class, 'connections'],
        'methods' => ['GET'],
    ],
    'api_oauth_connection_revoke' => [
        'path' => '/api/oauth/connections/{connectionId}',
        'controller' => [ConsentController::class, 'revoke'],
        'methods' => ['DELETE'],
    ],
    'api_projects_list' => [
        'path' => '/api/projects',
        'controller' => [ProjectController::class, 'listProjects'],
        'methods' => ['GET'],
    ],
    'api_project_create' => [
        'path' => '/api/projects',
        'controller' => [ProjectController::class, 'create'],
        'methods' => ['POST'],
    ],
    'api_project_get' => [
        'path' => '/api/projects/{projectId}',
        'controller' => [ProjectController::class, 'get'],
        'methods' => ['GET'],
    ],
    'api_project_rename' => [
        'path' => '/api/projects/{projectId}',
        'controller' => [ProjectController::class, 'rename'],
        'methods' => ['PUT'],
    ],
    'api_project_update_info' => [
        'path' => '/api/projects/{projectId}/info',
        'controller' => [ProjectController::class, 'updateInfo'],
        'methods' => ['PUT'],
    ],
    'api_project_timezone' => [
        'path' => '/api/projects/{projectId}/timezone',
        'controller' => [ProjectController::class, 'setTimezone'],
        'methods' => ['PUT'],
    ],
    'api_project_delete' => [
        'path' => '/api/projects/{projectId}',
        'controller' => [ProjectController::class, 'delete'],
        'methods' => ['DELETE'],
    ],
    'api_project_archive' => [
        'path' => '/api/projects/{projectId}/archive',
        'controller' => [ProjectController::class, 'archive'],
        'methods' => ['POST'],
    ],
    'api_project_restore' => [
        'path' => '/api/projects/{projectId}/restore',
        'controller' => [ProjectController::class, 'restore'],
        'methods' => ['POST'],
    ],
    'api_project_set_favourite' => [
        'path' => '/api/projects/{projectId}/favourite',
        'controller' => [ProjectController::class, 'setFavourite'],
        'methods' => ['PUT'],
    ],
    'api_project_presence_heartbeat' => [
        'path' => '/api/projects/{projectId}/presence/heartbeat',
        'controller' => [ProjectController::class, 'touchPresence'],
        'methods' => ['POST'],
    ],
    'api_project_member_add' => [
        'path' => '/api/projects/{projectId}/members',
        'controller' => [ProjectController::class, 'addMember'],
        'methods' => ['POST'],
    ],
    'api_project_member_change_role' => [
        'path' => '/api/projects/{projectId}/members/{userId}',
        'controller' => [ProjectController::class, 'changeMemberRole'],
        'methods' => ['PUT'],
    ],
    'api_project_member_remove' => [
        'path' => '/api/projects/{projectId}/members/{userId}',
        'controller' => [ProjectController::class, 'removeMember'],
        'methods' => ['DELETE'],
    ],
    'api_user_search' => [
        'path' => '/api/users/search',
        'controller' => [UserController::class, 'search'],
        'methods' => ['GET'],
    ],
    'api_registration_settings_get' => [
        'path' => '/api/admin/registration-settings',
        'controller' => [RegistrationSettingsController::class, 'show'],
        'methods' => ['GET'],
    ],
    'api_registration_settings_update' => [
        'path' => '/api/admin/registration-settings',
        'controller' => [RegistrationSettingsController::class, 'update'],
        'methods' => ['PUT'],
    ],
    'api_registration_email_template_update' => [
        'path' => '/api/admin/registration-settings/emails/{kind}',
        'controller' => [RegistrationSettingsController::class, 'updateTemplate'],
        'methods' => ['PUT'],
    ],
    'api_registration_email_template_reset' => [
        'path' => '/api/admin/registration-settings/emails/{kind}',
        'controller' => [RegistrationSettingsController::class, 'resetTemplate'],
        'methods' => ['DELETE'],
    ],
    'api_registration_email_template_test' => [
        'path' => '/api/admin/registration-settings/emails/{kind}/test',
        'controller' => [RegistrationSettingsController::class, 'sendTest'],
        'methods' => ['POST'],
    ],
    'api_users_list' => [
        'path' => '/api/users',
        'controller' => [UserController::class, 'list'],
        'methods' => ['GET'],
    ],
    'api_user_create' => [
        'path' => '/api/users',
        'controller' => [UserController::class, 'create'],
        'methods' => ['POST'],
    ],
    'api_user_confirm' => [
        'path' => '/api/users/{userId}/confirm',
        'controller' => [UserController::class, 'confirmUser'],
        'methods' => ['POST'],
    ],
    'api_user_promote_news_maker' => [
        'path' => '/api/users/{userId}/news-maker',
        'controller' => [UserController::class, 'promoteNewsMaker'],
        'methods' => ['POST'],
    ],
    'api_user_demote_news_maker' => [
        'path' => '/api/users/{userId}/news-maker',
        'controller' => [UserController::class, 'demoteNewsMaker'],
        'methods' => ['DELETE'],
    ],
    'api_user_delete' => [
        'path' => '/api/users/{userId}',
        'controller' => [UserController::class, 'delete'],
        'methods' => ['DELETE'],
    ],
    'api_user_purge' => [
        'path' => '/api/users/{userId}/purge',
        'controller' => [UserController::class, 'purge'],
        'methods' => ['POST'],
    ],
    'api_user_role_update' => [
        'path' => '/api/users/{userId}/role',
        'controller' => [UserController::class, 'updateRole'],
        'methods' => ['PUT'],
    ],
    'api_news_list' => [
        'path' => '/api/news',
        'controller' => [NewsController::class, 'list'],
        'methods' => ['GET'],
    ],
    'api_news_create' => [
        'path' => '/api/news',
        'controller' => [NewsController::class, 'create'],
        'methods' => ['POST'],
    ],
    'api_news_update' => [
        'path' => '/api/news/{newsPostId}',
        'controller' => [NewsController::class, 'update'],
        'methods' => ['PUT'],
    ],
    'api_news_delete' => [
        'path' => '/api/news/{newsPostId}',
        'controller' => [NewsController::class, 'delete'],
        'methods' => ['DELETE'],
    ],
    'api_wiki_articles_list' => [
        'path' => '/api/wiki/articles',
        'controller' => [WikiController::class, 'list'],
        'methods' => ['GET'],
    ],
    'api_wiki_article_get' => [
        'path' => '/api/wiki/articles/{slug}',
        'controller' => [WikiController::class, 'get'],
        'methods' => ['GET'],
    ],
    'api_wiki_article_save' => [
        'path' => '/api/wiki/articles/{slug}',
        'controller' => [WikiController::class, 'save'],
        'methods' => ['PUT'],
    ],
    'api_wiki_slugify' => [
        'path' => '/api/wiki/slugify',
        'controller' => [WikiController::class, 'slugify'],
        'methods' => ['GET'],
    ],
    'api_wiki_suggest' => [
        'path' => '/api/wiki/suggest',
        'controller' => [WikiController::class, 'suggest'],
        'methods' => ['GET'],
    ],
    'api_user_avatar_update' => [
        'path' => '/api/users/me/avatar',
        'controller' => [UserAvatarController::class, 'update'],
        'methods' => ['POST'],
    ],
    'api_user_avatar_delete' => [
        'path' => '/api/users/me/avatar',
        'controller' => [UserAvatarController::class, 'delete'],
        'methods' => ['DELETE'],
    ],
    'api_user_avatar_get' => [
        'path' => '/api/users/{userId}/avatar',
        'controller' => [UserAvatarController::class, 'get'],
        'methods' => ['GET'],
    ],
    'api_user_color_update' => [
        'path' => '/api/users/me/color',
        'controller' => [UserColorController::class, 'update'],
        'methods' => ['PUT'],
    ],
    'api_user_display_name_update' => [
        'path' => '/api/users/me/display-name',
        'controller' => [UserDisplayNameController::class, 'update'],
        'methods' => ['PUT'],
    ],
    'api_user_preferences_update' => [
        'path' => '/api/users/me/preferences',
        'controller' => [UserPreferencesController::class, 'update'],
        'methods' => ['PUT'],
    ],
    'api_user_notification_settings_update' => [
        'path' => '/api/users/me/notification-settings',
        'controller' => [UserNotificationSettingsController::class, 'update'],
        'methods' => ['PUT'],
    ],
    'api_user_telegram_link_token' => [
        'path' => '/api/users/me/telegram/link-token',
        'controller' => [UserNotificationSettingsController::class, 'createTelegramLink'],
        'methods' => ['POST'],
    ],
    'api_board_get' => [
        'path' => '/api/projects/{projectId}/board',
        'controller' => [BoardController::class, 'get'],
        'methods' => ['GET'],
    ],
    'api_daily_my_cards' => [
        'path' => '/api/daily/my-cards',
        'controller' => [DailyController::class, 'myCards'],
        'methods' => ['GET'],
    ],
    'api_daily_get' => [
        'path' => '/api/daily',
        'controller' => [DailyController::class, 'get'],
        'methods' => ['GET'],
    ],
    'api_realtime_token' => [
        'path' => '/api/realtime/token',
        'controller' => [RealtimeController::class, 'token'],
        'methods' => ['GET'],
    ],
    'api_user_realtime_token' => [
        'path' => '/api/realtime/user-token',
        'controller' => [UserRealtimeController::class, 'token'],
        'methods' => ['GET'],
    ],
    'api_online_presence_token' => [
        'path' => '/api/realtime/online-token',
        'controller' => [OnlinePresenceController::class, 'token'],
        'methods' => ['GET'],
    ],
    'api_user_events_list' => [
        'path' => '/api/user-events',
        'controller' => [UserEventController::class, 'index'],
        'methods' => ['GET'],
    ],
    'api_user_events_unread_count' => [
        'path' => '/api/user-events/unread-count',
        'controller' => [UserEventController::class, 'unreadCount'],
        'methods' => ['GET'],
    ],
    'api_user_events_seen' => [
        'path' => '/api/user-events/seen',
        'controller' => [UserEventController::class, 'seen'],
        'methods' => ['POST'],
    ],
    'api_user_events_item_seen' => [
        'path' => '/api/user-events/{eventId}/seen',
        'controller' => [UserEventController::class, 'itemSeen'],
        'methods' => ['POST'],
    ],
    'api_call_token' => [
        'path' => '/api/call/token',
        'controller' => [CallController::class, 'token'],
        'methods' => ['GET'],
    ],
    'api_call_check' => [
        'path' => '/api/call/check',
        'controller' => [CallController::class, 'check'],
        'methods' => ['GET'],
    ],
    'api_call_rooms' => [
        'path' => '/api/call/rooms',
        'controller' => [CallController::class, 'rooms'],
        'methods' => ['GET'],
    ],
    'api_call_join' => [
        'path' => '/api/projects/{projectId}/call/join',
        'controller' => [CallController::class, 'join'],
        'methods' => ['POST'],
    ],
    'api_call_leave' => [
        'path' => '/api/projects/{projectId}/call/leave',
        'controller' => [CallController::class, 'leave'],
        'methods' => ['POST'],
    ],
    'api_call_heartbeat' => [
        'path' => '/api/projects/{projectId}/call/heartbeat',
        'controller' => [CallController::class, 'heartbeat'],
        'methods' => ['POST'],
    ],
    'api_call_signal' => [
        'path' => '/api/projects/{projectId}/call/signal',
        'controller' => [CallController::class, 'signal'],
        'methods' => ['POST'],
    ],
    'api_call_invite' => [
        'path' => '/api/projects/{projectId}/call/invite',
        'controller' => [CallController::class, 'invite'],
        'methods' => ['POST'],
    ],
    'api_call_decline' => [
        'path' => '/api/projects/{projectId}/call/decline',
        'controller' => [CallController::class, 'decline'],
        'methods' => ['POST'],
    ],
    'api_column_create' => [
        'path' => '/api/projects/{projectId}/columns',
        'controller' => [BoardController::class, 'createColumn'],
        'methods' => ['POST'],
    ],
    'api_column_rename' => [
        'path' => '/api/columns/{columnId}',
        'controller' => [BoardController::class, 'renameColumn'],
        'methods' => ['PUT'],
    ],
    'api_column_delete' => [
        'path' => '/api/columns/{columnId}',
        'controller' => [BoardController::class, 'deleteColumn'],
        'methods' => ['DELETE'],
    ],
    'api_column_reorder' => [
        'path' => '/api/columns/{columnId}/reorder',
        'controller' => [BoardController::class, 'reorderColumn'],
        'methods' => ['PUT'],
    ],
    'api_column_cards_purge' => [
        'path' => '/api/columns/{columnId}/cards',
        'controller' => [BoardController::class, 'purgeColumnCards'],
        'methods' => ['DELETE'],
    ],
    'api_column_daily_tasks' => [
        'path' => '/api/columns/{columnId}/daily-tasks',
        'controller' => [BoardController::class, 'setColumnDailyTasks'],
        'methods' => ['PUT'],
    ],
    'api_card_create' => [
        'path' => '/api/columns/{columnId}/cards',
        'controller' => [BoardController::class, 'createCard'],
        'methods' => ['POST'],
    ],
    'api_card_update' => [
        'path' => '/api/cards/{cardId}',
        'controller' => [BoardController::class, 'updateCard'],
        'methods' => ['PUT'],
    ],
    'api_card_archive' => [
        'path' => '/api/cards/{cardId}',
        'controller' => [BoardController::class, 'archiveCard'],
        'methods' => ['DELETE'],
    ],
    'api_card_restore' => [
        'path' => '/api/cards/{cardId}/restore',
        'controller' => [BoardController::class, 'restoreCard'],
        'methods' => ['POST'],
    ],
    'api_card_publish' => [
        'path' => '/api/cards/{cardId}/publish',
        'controller' => [BoardController::class, 'publishCard'],
        'methods' => ['POST'],
    ],
    'api_card_delete' => [
        'path' => '/api/cards/{cardId}/permanent',
        'controller' => [BoardController::class, 'deleteCard'],
        'methods' => ['DELETE'],
    ],
    'api_card_move' => [
        'path' => '/api/cards/{cardId}/move',
        'controller' => [BoardController::class, 'moveCard'],
        'methods' => ['PUT'],
    ],
    'api_card_labels' => [
        'path' => '/api/cards/{cardId}/labels',
        'controller' => [BoardController::class, 'setCardLabels'],
        'methods' => ['PUT'],
    ],
    'api_card_assignees' => [
        'path' => '/api/cards/{cardId}/assignees',
        'controller' => [BoardController::class, 'setCardAssignees'],
        'methods' => ['PUT'],
    ],
    'api_card_executor' => [
        'path' => '/api/cards/{cardId}/executor',
        'controller' => [BoardController::class, 'setCardExecutor'],
        'methods' => ['PUT'],
    ],
    'api_card_due_date' => [
        'path' => '/api/cards/{cardId}/due-date',
        'controller' => [BoardController::class, 'setCardDueDate'],
        'methods' => ['PUT'],
    ],
    'api_card_linked_card' => [
        'path' => '/api/cards/{cardId}/linked-card',
        'controller' => [BoardController::class, 'setCardLinkedCard'],
        'methods' => ['PUT'],
    ],
    'api_card_recurrence' => [
        'path' => '/api/cards/{cardId}/recurrence',
        'controller' => [BoardController::class, 'setCardRecurrence'],
        'methods' => ['PUT'],
    ],
    'api_card_checklist_item_add' => [
        'path' => '/api/cards/{cardId}/checklist',
        'controller' => [BoardController::class, 'addChecklistItem'],
        'methods' => ['POST'],
    ],
    'api_card_checklist_item_done' => [
        'path' => '/api/cards/{cardId}/checklist/{itemId}',
        'controller' => [BoardController::class, 'setChecklistItemDone'],
        'methods' => ['PUT'],
    ],
    'api_card_checklist_item_remove' => [
        'path' => '/api/cards/{cardId}/checklist/{itemId}',
        'controller' => [BoardController::class, 'removeChecklistItem'],
        'methods' => ['DELETE'],
    ],
    'api_card_checklist_item_reorder' => [
        'path' => '/api/cards/{cardId}/checklist/{itemId}/position',
        'controller' => [BoardController::class, 'reorderChecklistItem'],
        'methods' => ['PUT'],
    ],
    'api_card_complete' => [
        'path' => '/api/cards/{cardId}/complete',
        'controller' => [BoardController::class, 'completeCard'],
        'methods' => ['POST'],
    ],
    'api_card_uncomplete' => [
        'path' => '/api/cards/{cardId}/uncomplete',
        'controller' => [BoardController::class, 'uncompleteCard'],
        'methods' => ['POST'],
    ],
    'api_card_get' => [
        'path' => '/api/cards/{cardId}',
        'controller' => [BoardController::class, 'getCard'],
        'methods' => ['GET'],
    ],
    'api_card_seen' => [
        'path' => '/api/cards/{cardId}/seen',
        'controller' => [BoardController::class, 'markCardSeen'],
        'methods' => ['POST'],
    ],
    'api_card_comment_create' => [
        'path' => '/api/cards/{cardId}/comments',
        'controller' => [BoardController::class, 'createComment'],
        'methods' => ['POST'],
    ],
    'api_card_comment_update' => [
        'path' => '/api/comments/{commentId}',
        'controller' => [BoardController::class, 'updateComment'],
        'methods' => ['PUT'],
    ],
    'api_card_comment_delete' => [
        'path' => '/api/comments/{commentId}',
        'controller' => [BoardController::class, 'deleteComment'],
        'methods' => ['DELETE'],
    ],
    'api_card_attachment_create' => [
        'path' => '/api/cards/{cardId}/attachments',
        'controller' => [AttachmentController::class, 'createCardAttachment'],
        'methods' => ['POST'],
    ],
    'api_card_attachment_delete' => [
        'path' => '/api/cards/{cardId}/attachments/{attachmentId}',
        'controller' => [AttachmentController::class, 'deleteCardAttachment'],
        'methods' => ['DELETE'],
    ],
    'api_comment_attachment_delete' => [
        'path' => '/api/comments/{commentId}/attachments/{attachmentId}',
        'controller' => [AttachmentController::class, 'deleteCommentAttachment'],
        'methods' => ['DELETE'],
    ],
    'api_attachment_download' => [
        'path' => '/api/attachments/{attachmentId}',
        'controller' => [AttachmentController::class, 'download'],
        'methods' => ['GET'],
    ],
    'api_attachment_thumbnail' => [
        'path' => '/api/attachments/{attachmentId}/thumbnail',
        'controller' => [AttachmentController::class, 'thumbnail'],
        'methods' => ['GET'],
    ],
    'api_label_create' => [
        'path' => '/api/projects/{projectId}/labels',
        'controller' => [BoardController::class, 'createLabel'],
        'methods' => ['POST'],
    ],
    'api_label_update' => [
        'path' => '/api/labels/{labelId}',
        'controller' => [BoardController::class, 'updateLabel'],
        'methods' => ['PUT'],
    ],
    'api_label_delete' => [
        'path' => '/api/labels/{labelId}',
        'controller' => [BoardController::class, 'deleteLabel'],
        'methods' => ['DELETE'],
    ],
    'api_chat_messages_list' => [
        'path' => '/api/projects/{projectId}/chat/messages',
        'controller' => [ChatController::class, 'messages'],
        'methods' => ['GET'],
    ],
    'api_chat_message_post' => [
        'path' => '/api/projects/{projectId}/chat/messages',
        'controller' => [ChatController::class, 'post'],
        'methods' => ['POST'],
    ],
    'api_chat_message_edit' => [
        'path' => '/api/chat/messages/{messageId}',
        'controller' => [ChatController::class, 'edit'],
        'methods' => ['PUT'],
    ],
    'api_chat_message_delete' => [
        'path' => '/api/chat/messages/{messageId}',
        'controller' => [ChatController::class, 'delete'],
        'methods' => ['DELETE'],
    ],
    'api_chat_message_file' => [
        'path' => '/api/chat/messages/{messageId}/file',
        'controller' => [ChatController::class, 'download'],
        'methods' => ['GET'],
    ],
    'api_chat_read' => [
        'path' => '/api/projects/{projectId}/chat/read',
        'controller' => [ChatController::class, 'markRead'],
        'methods' => ['POST'],
    ],
    'api_chat_unread' => [
        'path' => '/api/projects/{projectId}/chat/unread',
        'controller' => [ChatController::class, 'unread'],
        'methods' => ['GET'],
    ],
    'api_chat_board_settings_get' => [
        'path' => '/api/projects/{projectId}/chat/settings',
        'controller' => [ChatController::class, 'boardSettings'],
        'methods' => ['GET'],
    ],
    'api_chat_board_settings_update' => [
        'path' => '/api/projects/{projectId}/chat/settings',
        'controller' => [ChatController::class, 'updateBoardSettings'],
        'methods' => ['PUT'],
    ],
    'api_chat_settings_get' => [
        'path' => '/api/admin/chat-settings',
        'controller' => [ChatController::class, 'settings'],
        'methods' => ['GET'],
    ],
    'api_chat_settings_update' => [
        'path' => '/api/admin/chat-settings',
        'controller' => [ChatController::class, 'updateSettings'],
        'methods' => ['PUT'],
    ],
]);

return $config;
