<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Board\Domain\Entity\Attachment;
use App\Board\Domain\Entity\Board;
use App\Board\Domain\Entity\Card;
use App\Board\Domain\Entity\Column;
use App\Board\Domain\Entity\Comment;
use App\Board\Domain\Entity\Label;
use App\Board\Domain\Enum\ColumnKind;
use App\Board\Domain\Repository\AttachmentRepository;
use App\Board\Domain\Repository\BoardRepository;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\ColumnRepository;
use App\Board\Domain\Repository\CommentRepository;
use App\Board\Domain\Repository\LabelRepository;
use App\Chat\Domain\Entity\ChatMessage;
use App\Chat\Domain\Repository\ChatMessageRepository;
use App\Chat\Domain\ValueObject\ChatFile;
use App\Board\Domain\ValueObject\RecurrenceRule;
use App\News\Domain\Entity\NewsPost;
use App\News\Domain\Repository\NewsPostRepository;
use App\Project\Domain\Entity\Project;
use App\Project\Domain\Entity\ProjectMember;
use App\Project\Domain\Enum\MemberRole;
use App\Project\Domain\Repository\ProjectMemberRepository;
use App\Project\Domain\Repository\ProjectRepository;
use App\Shared\Application\Storage\FileStorage;
use App\Shared\Infrastructure\Security\SecurityUser;
use App\Tests\Integration\DatabaseTestCase;
use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\ValueObject\UserRole;
use App\Wiki\Domain\Entity\WikiArticle;
use App\Wiki\Domain\Port\WikiPageStorage;
use App\Wiki\Domain\Repository\WikiArticleRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Ramsey\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Routing\RouterInterface;

/**
 * Route × actor matrix over the HTTP edge: every route must answer the agreed
 * status for anonymous, non-member, project member, project admin, global admin,
 * site admin (ROLE_ADMIN), moderator (ROLE_MODERATOR) and news maker actors.
 * One request per test on a freshly reset database.
 */
final class AclMatrixTest extends DatabaseTestCase
{
    private KernelBrowser $client;

    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        // createClient() must run before the kernel is booted any other way.
        $this->client = self::createClient();
        $this->prepareDatabase();
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

    #[DataProvider('aclMatrix')]
    public function testAclMatrix(string $route, string $actor, int $expectedStatus): void
    {
        // Rate limiter windows span the whole suite run; the matrix asserts ACLs, not limits.
        foreach (['limiter.oauth_register', 'limiter.mcp_failed_auth'] as $limiterId) {
            if (self::getContainer()->has($limiterId)) {
                /** @var RateLimiterFactoryInterface $factory */
                $factory = self::getContainer()->get($limiterId);
                $factory->create('127.0.0.1')->reset();
            }
        }

        $fx = $this->seedFixture();
        /** @var array{0: string, 1: string, 2: array<string, mixed>|null, 3?: array<string, UploadedFile>} $spec */
        $spec = $this->routes($fx)[$route];
        [$method, $path, $body] = $spec;
        $files = $spec[3] ?? [];

        if ($actor !== 'anon') {
            $this->client->loginUser(SecurityUser::fromUser($fx['users'][$actor]));
        }

        if ($files === []) {
            $this->client->request(
                $method,
                $path,
                [],
                [],
                // the SPA is a browser: same-origin fetches carry Sec-Fetch-Site
                ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_SEC_FETCH_SITE' => 'same-origin'],
                $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR),
            );
        } else {
            $this->client->request(
                $method,
                $path,
                $body ?? [],
                $files,
                ['CONTENT_TYPE' => 'multipart/form-data', 'HTTP_ACCEPT' => 'application/json'],
            );
        }

        self::assertSame(
            $expectedStatus,
            $this->client->getResponse()->getStatusCode(),
            sprintf('%s as %s', $route, $actor),
        );
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function aclMatrix(): iterable
    {
        foreach (self::matrix() as $route => $byActor) {
            foreach ($byActor as $actor => $expectedStatus) {
                yield sprintf('%s as %s', $route, $actor) => [$route, $actor, $expectedStatus];
            }
        }
    }

    public function testEveryApiRouteIsCovered(): void
    {
        /** @var RouterInterface $router */
        $router = self::getContainer()->get('router');
        $apiRoutes = array_values(
            array_filter(
                array_keys($router->getRouteCollection()->all()),
                static fn(string $name): bool => str_starts_with($name, 'api_'),
            )
        );
        $covered = array_keys(self::matrix());

        sort($apiRoutes);
        sort($covered);

        self::assertSame($apiRoutes, $covered);
    }

    public function testStickerCardIsDeletedImmediatelyByAPlainMember(): void
    {
        $fx = $this->seedFixture();

        self::assertSame(204, $this->requestAs($fx, 'other', 'DELETE', '/api/cards/' . $fx['stickerCardId'] . '/permanent'));
    }

    public function testTaskCardDeletionRequiresArchiving(): void
    {
        $fx = $this->seedFixture();

        self::assertSame(409, $this->requestAs($fx, 'member', 'DELETE', '/api/cards/' . $fx['cardId'] . '/permanent'));
    }

    public function testPurgingATaskColumnIsRejected(): void
    {
        $fx = $this->seedFixture();

        self::assertSame(400, $this->requestAs($fx, 'member', 'DELETE', '/api/columns/' . $fx['columnId'] . '/cards'));
    }

    public function testGlobalAdminCannotChangeGlobalAdminRole(): void
    {
        $fx = $this->seedFixture();

        self::assertSame(
            403,
            $this->requestWithBodyAs($fx, 'global', 'PUT', '/api/users/' . $fx['users']['global2']->id() . '/role', ['role' => 'ROLE_USER']),
        );
    }

    public function testGlobalAdminRoleIsRejectedByValidation(): void
    {
        $fx = $this->seedFixture();

        self::assertSame(
            400,
            $this->requestWithBodyAs($fx, 'global', 'PUT', '/api/users/' . $fx['users']['candidate']->id() . '/role', ['role' => 'ROLE_GLOBAL_ADMIN']),
        );
    }

    public function testSiteAdminCannotChangeAdminRole(): void
    {
        $fx = $this->seedFixture();

        self::assertSame(
            403,
            $this->requestWithBodyAs($fx, 'siteadmin', 'PUT', '/api/users/' . $fx['users']['admin2']->id() . '/role', ['role' => 'ROLE_USER']),
        );
    }

    public function testSiteAdminCannotAssignAdminRole(): void
    {
        $fx = $this->seedFixture();

        self::assertSame(
            403,
            $this->requestWithBodyAs($fx, 'siteadmin', 'PUT', '/api/users/' . $fx['users']['candidate']->id() . '/role', ['role' => 'ROLE_ADMIN']),
        );
    }

    public function testSiteAdminCannotDeleteAdmin(): void
    {
        $fx = $this->seedFixture();

        self::assertSame(403, $this->requestAs($fx, 'siteadmin', 'DELETE', '/api/users/' . $fx['users']['admin2']->id()));
    }

    public function testSiteAdminCannotDeleteGlobalAdmin(): void
    {
        $fx = $this->seedFixture();

        self::assertSame(403, $this->requestAs($fx, 'siteadmin', 'DELETE', '/api/users/' . $fx['users']['global2']->id()));
    }

    public function testSelfRoleChangeIsRejected(): void
    {
        $fx = $this->seedFixture();

        self::assertSame(
            403,
            $this->requestWithBodyAs($fx, 'siteadmin', 'PUT', '/api/users/' . $fx['users']['siteadmin']->id() . '/role', ['role' => 'ROLE_USER']),
        );
    }

    /**
     * @param array{users: array<string, User>} $fx
     */
    private function requestAs(array $fx, string $actor, string $method, string $path): int
    {
        $this->client->loginUser(SecurityUser::fromUser($fx['users'][$actor]));
        $this->client->request($method, $path, [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ]);

        return $this->client->getResponse()->getStatusCode();
    }

    /**
     * @param array{users: array<string, User>} $fx
     * @param array<string, mixed>|null $body
     */
    private function requestWithBodyAs(array $fx, string $actor, string $method, string $path, ?array $body): int
    {
        $this->client->loginUser(SecurityUser::fromUser($fx['users'][$actor]));
        $this->client->request(
            $method,
            $path,
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_SEC_FETCH_SITE' => 'same-origin',
            ],
            $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR),
        );

        return $this->client->getResponse()->getStatusCode();
    }

    /**
     * @return array<string, array<string, int>>
     */
    private static function matrix(): array
    {
        return [
            // Authenticated users only
            'api_projects_list' => self::userRoute(200),
            'api_project_create' => self::userRoute(201),
            'api_user_search' => self::userRoute(200),
            'api_auth_me' => self::userRoute(200),
            'api_auth_password' => self::userRoute(200),
            'api_mcp_info' => self::userRoute(200),
            'api_mcp_token' => self::userRoute(201),
            // OAuth: machine endpoints are public; an empty request is refused in OAuth's shape
            'api_oauth_register' => self::publicRoute(400),
            'api_oauth_token' => self::publicRoute(401),
            'api_oauth_authorize_show' => self::userRoute(400),
            'api_oauth_authorize' => self::userRoute(400),
            'api_oauth_connections' => self::userRoute(200),
            'api_oauth_connection_revoke' => self::userRoute(404),
            'api_user_avatar_update' => self::userRoute(200),
            'api_user_avatar_delete' => self::userRoute(204),
            'api_user_avatar_get' => self::userRoute(200),
            'api_user_color_update' => self::userRoute(200),
            'api_user_display_name_update' => self::userRoute(200),
            'api_user_preferences_update' => self::userRoute(200),
            'api_user_notification_settings_update' => self::userRoute(200),
            'api_user_telegram_link_token' => self::userRoute(200),
            'api_call_token' => self::userRoute(200),
            'api_call_check' => self::userRoute(200),
            'api_call_rooms' => self::userRoute(200),
            'api_user_realtime_token' => self::userRoute(200),
            'api_online_presence_token' => self::userRoute(200),
            'api_user_events_list' => self::userRoute(200),
            'api_user_events_unread_count' => self::userRoute(200),
            'api_user_events_seen' => self::userRoute(204),
            'api_user_events_item_seen' => self::userRoute(204),
            'api_daily_get' => self::userRoute(200),
            'api_daily_my_cards' => self::userRoute(200),

            // Public
            'api_ping' => self::publicRoute(200),
            'api_auth_register' => ['anon' => 201],
            'api_auth_config' => ['anon' => 200],
            'api_auth_resend_confirmation' => ['anon' => 200],
            'api_auth_forgot_password' => ['anon' => 200],
            'api_auth_reset_password' => ['anon' => 400],
            'api_auth_confirm' => ['anon' => 200],
            'api_auth_login' => ['anon' => 200],

            // Project members
            'api_project_get' => self::memberRoute(200),
            'api_board_get' => self::memberRoute(200),
            'api_realtime_token' => self::memberRoute(200),
            'api_call_join' => self::memberRoute(200),
            'api_call_leave' => self::memberRoute(204),
            'api_call_heartbeat' => self::memberRoute(200),
            // nobody is in the seeded room, so relaying and inviting are refused for members
            'api_call_signal' => self::memberRoute(409),
            'api_call_invite' => self::memberRoute(409),
            'api_call_decline' => self::memberRoute(204),
            'api_card_create' => self::memberRoute(201),
            'api_card_get' => self::memberRoute(200),
            'api_card_seen' => self::memberRoute(204),
            'api_card_move' => self::memberRoute(204),
            'api_card_labels' => self::memberRoute(204),
            'api_card_assignees' => self::memberRoute(204),
            'api_card_executor' => self::memberRoute(204),
            'api_card_due_date' => self::memberRoute(204),
            'api_card_linked_card' => self::memberRoute(204),
            'api_card_recurrence' => self::memberRoute(204),
            'api_card_checklist_item_add' => self::memberRoute(201),
            'api_card_checklist_item_done' => self::memberRoute(204),
            'api_card_checklist_item_remove' => self::memberRoute(204),
            'api_card_checklist_item_reorder' => self::memberRoute(204),
            'api_card_complete' => self::memberRoute(204),
            'api_card_uncomplete' => self::memberRoute(204),
            'api_card_comment_create' => self::memberRoute(201),
            'api_card_attachment_create' => self::memberRoute(201),
            'api_card_attachment_delete' => self::memberRoute(204),
            'api_attachment_download' => self::memberRoute(200),
            'api_attachment_thumbnail' => self::memberRoute(200),
            'api_label_create' => self::memberRoute(201),
            'api_label_update' => self::memberRoute(200),
            // Sticker cards are member-managed: any member may purge a sticker column.
            'api_column_cards_purge' => self::memberRoute(204),
            // Daily column flags are stored per user; a global admin without a
            // membership has nowhere to store the flag.
            'api_column_daily_tasks' => ['anon' => 401, 'outsider' => 403, 'member' => 200, 'other' => 200, 'admin' => 200, 'global' => 403, 'news' => 403],
            // Favourites are stored on the actor's own membership row; a global
            // admin without a membership has nowhere to store the flag.
            'api_project_set_favourite' => ['anon' => 401, 'outsider' => 403, 'member' => 204, 'other' => 204, 'admin' => 204, 'global' => 403, 'news' => 403],
            // Presence is stored on the membership row; a global admin without
            // one is accepted but nothing is written.
            'api_project_presence_heartbeat' => self::memberRoute(204),

            // Project admins
            'api_project_rename' => self::adminRoute(200),
            'api_project_update_info' => self::adminRoute(200),
            'api_project_timezone' => self::adminRoute(200),
            'api_project_archive' => self::adminRoute(200),
            'api_project_restore' => self::adminRoute(200),
            'api_project_member_add' => self::adminRoute(201),
            'api_project_member_change_role' => self::adminRoute(200),
            'api_project_member_remove' => self::adminRoute(204),
            'api_column_create' => self::adminRoute(201),
            'api_column_rename' => self::adminRoute(200),
            'api_column_reorder' => self::adminRoute(204),
            'api_column_delete' => self::adminRoute(204),
            'api_label_delete' => self::adminRoute(204),

            // Card editor: creator, project admin, global admin
            'api_card_update' => ['anon' => 401, 'outsider' => 403, 'member' => 200, 'other' => 403, 'admin' => 200, 'global' => 200],
            'api_card_archive' => ['anon' => 401, 'outsider' => 403, 'member' => 204, 'other' => 403, 'admin' => 204, 'global' => 204],
            'api_card_restore' => ['anon' => 401, 'outsider' => 403, 'member' => 204, 'other' => 403, 'admin' => 204, 'global' => 204],
            // Deletion: task cards only after archiving, and only for the creator or
            // a project admin; the matrix route targets the archived fixture card.
            'api_card_delete' => ['anon' => 401, 'outsider' => 403, 'member' => 204, 'other' => 403, 'admin' => 204, 'global' => 204],
            // Publish: creator only. A draft is invisible to everyone else, admins included.
            'api_card_publish' => ['anon' => 401, 'outsider' => 403, 'member' => 200, 'other' => 403, 'admin' => 403, 'global' => 403, 'news' => 403],

            // Comment editor: author only, admins do not override
            'api_card_comment_update' => ['anon' => 401, 'outsider' => 403, 'member' => 200, 'other' => 403, 'admin' => 403, 'global' => 403],

            // Comment manager: author or project/global admin
            'api_card_comment_delete' => ['anon' => 401, 'outsider' => 403, 'member' => 204, 'other' => 403, 'admin' => 204, 'global' => 204],
            'api_comment_attachment_delete' => ['anon' => 401, 'outsider' => 403, 'member' => 204, 'other' => 403, 'admin' => 204, 'global' => 204],

            // News feed: read for every authenticated user; create for global
            // admins and news makers; edit/delete for the author or a global admin.
            'api_news_list' => self::userRoute(200),
            'api_news_create' => ['anon' => 401, 'outsider' => 403, 'member' => 403, 'other' => 403, 'admin' => 403, 'global' => 201, 'news' => 201],
            'api_news_update' => ['anon' => 401, 'outsider' => 403, 'member' => 200, 'other' => 403, 'admin' => 403, 'global' => 200, 'news' => 403],
            'api_news_delete' => ['anon' => 401, 'outsider' => 403, 'member' => 204, 'other' => 403, 'admin' => 403, 'global' => 204, 'news' => 403],

            // Wiki: read for every authenticated user; edits for global admins
            // and news makers.
            'api_wiki_articles_list' => self::userRoute(200),
            'api_wiki_article_get' => self::userRoute(200),
            'api_wiki_article_save' => ['anon' => 401, 'outsider' => 403, 'member' => 403, 'other' => 403, 'admin' => 403, 'global' => 200, 'news' => 200],
            'api_wiki_slugify' => self::userRoute(200),
            'api_wiki_suggest' => self::userRoute(200),

            // Board chat: members read and write; only the author edits; the author or an admin deletes
            'api_chat_messages_list' => self::memberRoute(200),
            'api_chat_message_post' => self::memberRoute(201),
            'api_chat_message_file' => self::memberRoute(200),
            'api_chat_read' => self::memberRoute(204),
            'api_chat_unread' => self::memberRoute(200),
            'api_chat_message_edit' => ['anon' => 401, 'outsider' => 403, 'member' => 200, 'other' => 403, 'admin' => 403, 'global' => 403, 'news' => 403],
            'api_chat_message_delete' => ['anon' => 401, 'outsider' => 403, 'member' => 204, 'other' => 403, 'admin' => 204, 'global' => 204, 'news' => 403],
            'api_chat_board_settings_get' => self::adminRoute(200),
            'api_chat_board_settings_update' => self::adminRoute(200),
            // Board admins pass the access check; the seeded board has cards, so deletion is refused with 409
            'api_project_delete' => ['anon' => 401, 'outsider' => 403, 'member' => 403, 'other' => 403, 'admin' => 409, 'global' => 409],
            // Global admins only
            'api_chat_settings_get' => ['anon' => 401, 'outsider' => 403, 'member' => 403, 'other' => 403, 'admin' => 403, 'global' => 200, 'news' => 403],
            'api_chat_settings_update' => ['anon' => 401, 'outsider' => 403, 'member' => 403, 'other' => 403, 'admin' => 403, 'global' => 200, 'news' => 403],
            'api_registration_settings_get' => [
                'anon' => 401,
                'outsider' => 403,
                'member' => 403,
                'other' => 403,
                'admin' => 403,
                'global' => 200,
                'news' => 403,
                'siteadmin' => 403,
                'moderator' => 403
            ],
            'api_registration_settings_update' => [
                'anon' => 401,
                'outsider' => 403,
                'member' => 403,
                'other' => 403,
                'admin' => 403,
                'global' => 200,
                'news' => 403,
                'siteadmin' => 403,
                'moderator' => 403
            ],
            'api_registration_email_template_update' => [
                'anon' => 401,
                'outsider' => 403,
                'member' => 403,
                'other' => 403,
                'admin' => 403,
                'global' => 200,
                'news' => 403,
                'siteadmin' => 403,
                'moderator' => 403
            ],
            'api_registration_email_template_reset' => [
                'anon' => 401,
                'outsider' => 403,
                'member' => 403,
                'other' => 403,
                'admin' => 403,
                'global' => 200,
                'news' => 403,
                'siteadmin' => 403,
                'moderator' => 403
            ],
            'api_registration_email_template_test' => [
                'anon' => 401,
                'outsider' => 403,
                'member' => 403,
                'other' => 403,
                'admin' => 403,
                'global' => 200,
                'news' => 403,
                'siteadmin' => 403,
                'moderator' => 403
            ],

            'api_user_create' => ['anon' => 401, 'outsider' => 403, 'member' => 403, 'other' => 403, 'admin' => 403, 'global' => 201, 'news' => 403, 'siteadmin' => 403, 'moderator' => 403],
            'api_user_confirm' => ['anon' => 401, 'outsider' => 403, 'member' => 403, 'other' => 403, 'admin' => 403, 'global' => 200, 'news' => 403, 'siteadmin' => 403, 'moderator' => 403],
            'api_user_promote_news_maker' => [
                'anon' => 401,
                'outsider' => 403,
                'member' => 403,
                'other' => 403,
                'admin' => 403,
                'global' => 200,
                'news' => 403,
                'siteadmin' => 403,
                'moderator' => 403
            ],
            'api_user_demote_news_maker' => ['anon' => 401, 'outsider' => 403, 'member' => 403, 'other' => 403, 'admin' => 403, 'global' => 200, 'news' => 403, 'siteadmin' => 403, 'moderator' => 403],
            // User administration: global admins and site admins (ROLE_ADMIN)
            'api_users_list' => ['anon' => 401, 'outsider' => 403, 'member' => 403, 'other' => 403, 'admin' => 403, 'global' => 200, 'news' => 403, 'siteadmin' => 200, 'moderator' => 403],
            'api_user_delete' => ['anon' => 401, 'outsider' => 403, 'member' => 403, 'other' => 403, 'admin' => 403, 'global' => 200, 'news' => 403, 'siteadmin' => 200, 'moderator' => 403],
            'api_user_purge' => ['anon' => 401, 'outsider' => 403, 'member' => 403, 'other' => 403, 'admin' => 403, 'global' => 204, 'news' => 403, 'siteadmin' => 204, 'moderator' => 403],
            'api_user_role_update' => ['anon' => 401, 'outsider' => 403, 'member' => 403, 'other' => 403, 'admin' => 403, 'global' => 200, 'news' => 403, 'siteadmin' => 200, 'moderator' => 403],
        ];
    }

    /**
     * @return array<string, int>
     */
    private static function publicRoute(int $success): array
    {
        return ['anon' => $success, 'outsider' => $success, 'member' => $success, 'other' => $success, 'admin' => $success, 'global' => $success, 'news' => $success];
    }

    /**
     * @return array<string, int>
     */
    private static function userRoute(int $success): array
    {
        return ['anon' => 401, 'outsider' => $success, 'member' => $success, 'other' => $success, 'admin' => $success, 'global' => $success, 'news' => $success];
    }

    /**
     * @return array<string, int>
     */
    private static function memberRoute(int $success): array
    {
        return ['anon' => 401, 'outsider' => 403, 'member' => $success, 'other' => $success, 'admin' => $success, 'global' => $success, 'news' => 403];
    }

    /**
     * @return array<string, int>
     */
    private static function adminRoute(int $success): array
    {
        return ['anon' => 401, 'outsider' => 403, 'member' => 403, 'other' => 403, 'admin' => $success, 'global' => $success, 'news' => 403];
    }

    private function uploadedTextFile(): UploadedFile
    {
        $path = (string)tempnam(sys_get_temp_dir(), 'kanban-acl-');
        file_put_contents($path, 'hello upload');
        $this->temporaryFiles[] = $path;

        return new UploadedFile($path, 'upload.txt', 'text/plain', null, true);
    }

    private function uploadedImageFile(): UploadedFile
    {
        $path = (string)tempnam(sys_get_temp_dir(), 'kanban-acl-');
        file_put_contents($path, self::imagePngBytes());
        $this->temporaryFiles[] = $path;

        return new UploadedFile($path, 'avatar.png', 'image/png', null, true);
    }

    private static function imagePngBytes(): string
    {
        $image = imagecreatetruecolor(64, 64);
        self::assertNotFalse($image);
        ob_start();
        imagepng($image);

        return (string)ob_get_clean();
    }

    /**
     * Actors: member authored the seeded card, comment and news post; other is a
     * plain member; admin holds the project admin role; global and global2 are
     * global admins with no project membership; siteadmin and admin2 hold the
     * site ROLE_ADMIN (admin2 exists as a target for negative cases); moderator
     * holds the badge-only ROLE_MODERATOR; news holds the news-maker role;
     * outsider has no access at all; candidate is unconfirmed with a pending token.
     *
     * @return array{users: array<string, User>, projectId: string, columnId: string, column2Id: string, stickerColumnId: string, labelId: string, cardId: string, archivedCardId: string, stickerCardId: string, draftCardId: string, checklistItemId: string, commentId: string, chatMessageId: string, newsPostId: string, fileAttachmentId: string, thumbnailAttachmentId: string, commentAttachmentId: string, confirmationToken: string, purgeTargetId: string, wikiSlug: string, wikiExpectedHash: string}
     */
    private function seedFixture(): array
    {
        $usersRepo = $this->repo(UserRepository::class);
        $confirmationToken = 'candidate-confirmation-token';
        $passwordHash = self::getContainer()
            ->get(PasswordHasherFactoryInterface::class)
            ->getPasswordHasher(User::class)
            ->hash('secret123');
        $users = [];
        foreach (['outsider', 'member', 'other', 'admin', 'global', 'global2', 'news', 'candidate', 'siteadmin', 'admin2', 'moderator'] as $name) {
            $user = User::create(Uuid::uuid4(), sprintf('%s@acl.test', $name), $passwordHash, ucfirst($name));
            if ($name === 'global' || $name === 'global2') {
                $user->promoteToGlobalAdmin();
            }
            if ($name === 'siteadmin' || $name === 'admin2') {
                $user->assignRole(UserRole::ROLE_ADMIN);
            }
            if ($name === 'moderator') {
                $user->assignRole(UserRole::ROLE_MODERATOR);
            }
            if ($name === 'news') {
                $user->promoteToNewsMaker();
            }
            if ($name === 'candidate') {
                $user->beginEmailConfirmation(hash('sha256', $confirmationToken), new \DateTimeImmutable('+24 hours'));
            } else {
                $user->confirmAccount();
            }
            $usersRepo->save($user);
            $users[$name] = $user;
        }

        $purgeTarget = User::create(Uuid::uuid4(), 'purged@acl.test', $passwordHash, 'Purged');
        $purgeTarget->delete();
        $usersRepo->save($purgeTarget);

        $project = Project::create(Uuid::uuid4(), 'ACL project');
        $this->repo(ProjectRepository::class)->save($project);

        $board = Board::create(Uuid::uuid4(), $project->id(), 'ACL board');
        $this->repo(BoardRepository::class)->save($board);

        $todo = Column::create(Uuid::uuid4(), $board->id(), 'To Do', 0);
        $done = Column::create(Uuid::uuid4(), $board->id(), 'Done', 1);
        $stickerColumn = Column::create(Uuid::uuid4(), $board->id(), 'Stickers', 2, ColumnKind::Sticker);
        $columnsRepo = $this->repo(ColumnRepository::class);
        $columnsRepo->save($todo);
        $columnsRepo->save($done);
        $columnsRepo->save($stickerColumn);

        $label = Label::create(Uuid::uuid4(), $board->id(), 'Bug', '#ff0000');
        $this->repo(LabelRepository::class)->save($label);

        $card = Card::create(Uuid::uuid4(), $todo->id(), $users['member']->id(), 'Seed card', 'Seed description', 0);
        $card->changeRecurrence(RecurrenceRule::weekly([1, 2, 3]));
        $checklistItemId = Uuid::uuid4();
        $card->addChecklistItem($checklistItemId, 'Seed checklist item');
        $this->repo(CardRepository::class)->save($card);

        $archivedCard = Card::create(Uuid::uuid4(), $todo->id(), $users['member']->id(), 'Archived card', '', 1);
        $archivedCard->archive($users['member']->id());
        $this->repo(CardRepository::class)->save($archivedCard);

        $stickerCard = Card::create(Uuid::uuid4(), $stickerColumn->id(), $users['member']->id(), 'Sticker card', '', 0);
        $this->repo(CardRepository::class)->save($stickerCard);

        $draftCard = Card::create(Uuid::uuid4(), $todo->id(), $users['member']->id(), 'Draft card', '', 2, null, true);
        $this->repo(CardRepository::class)->save($draftCard);

        $comment = Comment::create(Uuid::uuid4(), $card->id(), $users['member']->id(), 'Seed comment');
        $this->repo(CommentRepository::class)->save($comment);

        $newsPost = NewsPost::create(Uuid::uuid4(), $users['member']->id(), 'Seed news');
        $this->repo(NewsPostRepository::class)->save($newsPost);

        $attachmentsRepo = $this->repo(AttachmentRepository::class);
        $fileAttachment = Attachment::create(
            Uuid::uuid4(),
            $card->id(),
            null,
            $users['member']->id(),
            'notes.txt',
            'acl/notes.txt',
            null,
            'text/plain',
            12,
        );
        $imageAttachment = Attachment::create(
            Uuid::uuid4(),
            $card->id(),
            null,
            $users['member']->id(),
            'photo.png',
            'acl/photo.png',
            'acl/photo-thumb.webp',
            'image/png',
            12,
            10,
            10,
        );
        $commentAttachment = Attachment::create(
            Uuid::uuid4(),
            $card->id(),
            $comment->id(),
            $users['member']->id(),
            'comment.txt',
            'acl/comment.txt',
            null,
            'text/plain',
            12,
        );
        $attachmentsRepo->save($fileAttachment);
        $attachmentsRepo->save($imageAttachment);
        $attachmentsRepo->save($commentAttachment);

        $storage = self::getContainer()->get(FileStorage::class);
        $storage->write('acl/notes.txt', 'hello upload');

        $chatMessage = ChatMessage::post(
            Uuid::uuid4(),
            $project->id(),
            $users['member']->id(),
            'Seed chat message',
            null,
            new ChatFile('chat.txt', 'acl/chat.txt', 'text/plain', 5),
            new \DateTimeImmutable(),
        );
        $this->repo(ChatMessageRepository::class)->save($chatMessage);
        $storage->write('acl/chat.txt', 'hello');
        $storage->write('acl/photo-thumb.webp', 'thumbnail');

        $wikiFile = "# ACL guide\n\nSeed wiki body\n";
        $wikiExpectedHash = hash('xxh3', $wikiFile);
        $this->repo(WikiArticleRepository::class)->save(
            WikiArticle::create(Uuid::uuid4(), 'acl-guide', 'ACL guide', $wikiExpectedHash),
        );
        self::getContainer()->get(WikiPageStorage::class)->write('acl-guide', $wikiFile);

        $avatarKey = 'avatars/' . $users['member']->id()->toString() . '/acl.webp';
        $users['member']->changeAvatar($avatarKey);
        $usersRepo->save($users['member']);
        $storage->write($avatarKey, self::imagePngBytes());

        $membersRepo = $this->repo(ProjectMemberRepository::class);
        $membersRepo->save(ProjectMember::create(Uuid::uuid4(), $project->id(), $users['member']->id(), MemberRole::Member));
        $membersRepo->save(ProjectMember::create(Uuid::uuid4(), $project->id(), $users['other']->id(), MemberRole::Member));
        $membersRepo->save(ProjectMember::create(Uuid::uuid4(), $project->id(), $users['admin']->id(), MemberRole::Admin));
        $this->em()->flush();

        return [
            'users' => $users,
            'projectId' => (string)$project->id(),
            'columnId' => (string)$todo->id(),
            'column2Id' => (string)$done->id(),
            'stickerColumnId' => (string)$stickerColumn->id(),
            'labelId' => (string)$label->id(),
            'cardId' => (string)$card->id(),
            'archivedCardId' => (string)$archivedCard->id(),
            'stickerCardId' => (string)$stickerCard->id(),
            'draftCardId' => (string)$draftCard->id(),
            'checklistItemId' => (string)$checklistItemId,
            'commentId' => (string)$comment->id(),
            'chatMessageId' => (string)$chatMessage->id(),
            'newsPostId' => (string)$newsPost->id(),
            'fileAttachmentId' => (string)$fileAttachment->id(),
            'thumbnailAttachmentId' => (string)$imageAttachment->id(),
            'commentAttachmentId' => (string)$commentAttachment->id(),
            'confirmationToken' => $confirmationToken,
            'purgeTargetId' => (string)$purgeTarget->id(),
            'wikiSlug' => 'acl-guide',
            'wikiExpectedHash' => $wikiExpectedHash,
        ];
    }

    /**
     * @param array{users: array<string, User>, projectId: string, columnId: string, column2Id: string, stickerColumnId: string, labelId: string, cardId: string, archivedCardId: string, stickerCardId: string, draftCardId: string, checklistItemId: string, commentId: string, newsPostId: string, fileAttachmentId: string, thumbnailAttachmentId: string, commentAttachmentId: string, confirmationToken: string, purgeTargetId: string, wikiSlug: string, wikiExpectedHash: string} $fx
     *
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>|null, 3?: array<string, UploadedFile>}>
     */
    private function routes(array $fx): array
    {
        $project = $fx['projectId'];
        $column = $fx['columnId'];
        $otherColumn = $fx['column2Id'];
        $card = $fx['cardId'];
        $comment = $fx['commentId'];
        $label = $fx['labelId'];
        $memberId = (string)$fx['users']['member']->id();
        $otherId = (string)$fx['users']['other']->id();
        $candidateId = (string)$fx['users']['candidate']->id();
        $purgeTargetId = $fx['purgeTargetId'];

        return [
            'api_projects_list' => ['GET', '/api/projects', null],
            'api_project_create' => ['POST', '/api/projects', ['name' => 'Created project']],
            'api_user_search' => ['GET', '/api/users/search?term=acl', null],
            'api_auth_me' => ['GET', '/api/auth/me', null],
            'api_mcp_info' => ['GET', '/api/mcp/info', null],
            'api_mcp_token' => ['POST', '/api/mcp/token', []],
            'api_oauth_register' => ['POST', '/api/oauth/register', []],
            'api_oauth_token' => ['POST', '/api/oauth/token', []],
            'api_oauth_authorize_show' => ['GET', '/api/oauth/authorize', null],
            'api_oauth_authorize' => ['POST', '/api/oauth/authorize', []],
            'api_oauth_connections' => ['GET', '/api/oauth/connections', null],
            'api_oauth_connection_revoke' => ['DELETE', '/api/oauth/connections/' . Uuid::uuid4()->toString(), null],
            'api_call_token' => ['GET', '/api/call/token', null],
            'api_call_check' => ['GET', '/api/call/check', null],
            'api_call_rooms' => ['GET', '/api/call/rooms', null],
            'api_user_realtime_token' => ['GET', '/api/realtime/user-token', null],
            'api_online_presence_token' => ['GET', '/api/realtime/online-token', null],
            'api_user_events_list' => ['GET', '/api/user-events', null],
            'api_user_events_unread_count' => ['GET', '/api/user-events/unread-count', null],
            'api_user_events_seen' => ['POST', '/api/user-events/seen', null],
            'api_user_events_item_seen' => ['POST', '/api/user-events/' . Uuid::uuid4() . '/seen', null],
            'api_daily_get' => ['GET', '/api/daily', null],
            'api_daily_my_cards' => ['GET', '/api/daily/my-cards', null],
            'api_auth_password' => ['POST', '/api/auth/password', ['currentPassword' => 'secret123', 'newPassword' => 'newsecret123', 'newPasswordConfirmation' => 'newsecret123']],
            'api_user_avatar_update' => ['POST', '/api/users/me/avatar', null, ['file' => $this->uploadedImageFile()]],
            'api_user_avatar_delete' => ['DELETE', '/api/users/me/avatar', null],
            'api_user_avatar_get' => ['GET', '/api/users/' . $memberId . '/avatar', null],
            'api_user_color_update' => ['PUT', '/api/users/me/color', ['color' => '#112233']],
            'api_user_display_name_update' => ['PUT', '/api/users/me/display-name', ['displayName' => 'Renamed']],
            'api_user_preferences_update' => ['PUT', '/api/users/me/preferences', ['notificationsKeepOpen' => true]],
            'api_user_notification_settings_update' => ['PUT', '/api/users/me/notification-settings', ['timezone' => 'Europe/Moscow', 'dndMode' => 'window', 'dndFrom' => '22:00', 'dndTo' => '08:00']],
            'api_user_telegram_link_token' => ['POST', '/api/users/me/telegram/link-token', null],
            'api_auth_register' => ['POST', '/api/auth/register', ['email' => 'newcomer@acl.test', 'password' => 'secret123']],
            'api_auth_config' => ['GET', '/api/auth/config', null],
            'api_auth_resend_confirmation' => ['POST', '/api/auth/resend-confirmation', ['email' => 'nobody@acl.test']],
            'api_auth_forgot_password' => ['POST', '/api/auth/forgot-password', ['email' => 'nobody@acl.test']],
            'api_auth_reset_password' => ['POST', '/api/auth/reset-password', ['token' => 'unknown-token', 'password' => 'secret123']],
            'api_chat_messages_list' => ['GET', "/api/projects/{$project}/chat/messages", null],
            'api_chat_message_post' => ['POST', "/api/projects/{$project}/chat/messages", ['body' => 'Hello chat']],
            'api_chat_message_edit' => ['PUT', "/api/chat/messages/{$fx['chatMessageId']}", ['body' => 'Edited']],
            'api_chat_message_delete' => ['DELETE', "/api/chat/messages/{$fx['chatMessageId']}", null],
            'api_chat_message_file' => ['GET', "/api/chat/messages/{$fx['chatMessageId']}/file", null],
            'api_chat_read' => ['POST', "/api/projects/{$project}/chat/read", []],
            'api_chat_unread' => ['GET', "/api/projects/{$project}/chat/unread", null],
            'api_chat_board_settings_get' => ['GET', "/api/projects/{$project}/chat/settings", null],
            'api_chat_board_settings_update' => ['PUT', "/api/projects/{$project}/chat/settings", ['retentionDays' => 30]],
            'api_chat_settings_get' => ['GET', '/api/admin/chat-settings', null],
            'api_chat_settings_update' => ['PUT', '/api/admin/chat-settings', ['maxRetentionDays' => 90, 'maxFileMegabytes' => 50]],
            'api_registration_settings_get' => ['GET', '/api/admin/registration-settings', null],
            'api_registration_settings_update' => ['PUT', '/api/admin/registration-settings', ['requestsPerHour' => 5, 'linkTtlHours' => 24, 'unconfirmedTtlHours' => 25]],
            'api_registration_email_template_update' => ['PUT', '/api/admin/registration-settings/emails/welcome', ['subject' => 'Hi', 'markdown' => 'Hi', 'html' => '<p>Hi</p>']],
            'api_registration_email_template_reset' => ['DELETE', '/api/admin/registration-settings/emails/welcome', null],
            'api_registration_email_template_test' => ['POST', '/api/admin/registration-settings/emails/welcome/test', ['email' => 'test@acl.test']],
            'api_auth_confirm' => ['POST', '/api/auth/confirm', ['token' => $fx['confirmationToken']]],
            'api_auth_login' => ['POST', '/api/auth/login', ['email' => 'member@acl.test', 'password' => 'secret123']],
            'api_ping' => ['GET', '/api/ping', null],

            'api_project_get' => ['GET', "/api/projects/$project", null],
            'api_project_update_info' => ['PUT', "/api/projects/$project/info", ['info' => 'acl info']],
            'api_project_timezone' => ['PUT', "/api/projects/$project/timezone", ['timezone' => 'Europe/Paris']],
            'api_board_get' => ['GET', "/api/projects/$project/board", null],
            'api_realtime_token' => ['GET', "/api/realtime/token?projectId=$project", null],
            'api_call_join' => ['POST', "/api/projects/$project/call/join", ['sessionId' => 'acl-session-1']],
            'api_call_leave' => ['POST', "/api/projects/$project/call/leave", ['sessionId' => 'acl-session-1']],
            'api_call_heartbeat' => ['POST', "/api/projects/$project/call/heartbeat", ['sessionId' => 'acl-session-1']],
            'api_call_signal' => [
                'POST',
                "/api/projects/$project/call/signal",
                ['sessionId' => 'acl-session-1', 'toUserId' => $otherId, 'toSessionId' => 'acl-session-2', 'kind' => 'offer', 'data' => ['sdp' => 'x']]
            ],
            'api_call_invite' => ['POST', "/api/projects/$project/call/invite", ['userId' => $otherId]],
            'api_call_decline' => ['POST', "/api/projects/$project/call/decline", ['fromUserId' => $memberId]],
            'api_column_create' => ['POST', "/api/projects/$project/columns", ['name' => 'New column']],
            'api_column_rename' => ['PUT', "/api/columns/$column", ['name' => 'Renamed column']],
            'api_column_daily_tasks' => ['PUT', "/api/columns/$column/daily-tasks", ['dailyTasks' => 'all']],
            'api_column_reorder' => ['PUT', "/api/columns/$column/reorder", ['targetIndex' => 1]],
            'api_card_create' => ['POST', "/api/columns/$column/cards", ['title' => 'Created card']],
            'api_card_get' => ['GET', "/api/cards/$card", null],
            'api_card_seen' => ['POST', "/api/cards/$card/seen", null],
            'api_card_move' => ['PUT', "/api/cards/$card/move", ['targetColumnId' => $otherColumn, 'targetIndex' => 0]],
            'api_card_labels' => ['PUT', "/api/cards/$card/labels", ['labelIds' => [$label]]],
            'api_card_assignees' => ['PUT', "/api/cards/$card/assignees", ['userIds' => [$memberId]]],
            'api_card_executor' => ['PUT', "/api/cards/$card/executor", ['executorId' => $memberId]],
            'api_card_due_date' => ['PUT', "/api/cards/$card/due-date", ['dueDate' => '2026-12-01']],
            'api_card_linked_card' => ['PUT', "/api/cards/$card/linked-card", ['linkedCardId' => null]],
            'api_card_recurrence' => ['PUT', "/api/cards/$card/recurrence", ['recurrence' => ['kind' => 'weekly', 'weekdays' => [1, 2, 3]]]],
            'api_card_checklist_item_add' => ['POST', "/api/cards/$card/checklist", ['text' => 'Created checklist item']],
            'api_card_checklist_item_done' => ['PUT', "/api/cards/$card/checklist/{$fx['checklistItemId']}", ['done' => true]],
            'api_card_checklist_item_remove' => ['DELETE', "/api/cards/$card/checklist/{$fx['checklistItemId']}", null],
            'api_card_checklist_item_reorder' => ['PUT', "/api/cards/$card/checklist/{$fx['checklistItemId']}/position", ['position' => 0]],
            'api_card_complete' => ['POST', "/api/cards/$card/complete", null],
            'api_card_uncomplete' => ['POST', "/api/cards/$card/uncomplete", null],
            'api_card_comment_create' => ['POST', "/api/cards/$card/comments", ['body' => 'Created comment']],
            'api_card_attachment_create' => ['POST', "/api/cards/$card/attachments", null, ['file' => $this->uploadedTextFile()]],
            'api_card_attachment_delete' => ['DELETE', "/api/cards/$card/attachments/{$fx['fileAttachmentId']}", null],
            'api_comment_attachment_delete' => ['DELETE', "/api/comments/$comment/attachments/{$fx['commentAttachmentId']}", null],
            'api_attachment_download' => ['GET', "/api/attachments/{$fx['fileAttachmentId']}", null],
            'api_attachment_thumbnail' => ['GET', "/api/attachments/{$fx['thumbnailAttachmentId']}/thumbnail", null],
            'api_label_create' => ['POST', "/api/projects/$project/labels", ['name' => 'New label', 'color' => '#00ff00']],
            'api_label_update' => ['PUT', "/api/labels/$label", ['name' => 'Renamed label', 'color' => '#0000ff']],

            'api_project_rename' => ['PUT', "/api/projects/$project", ['name' => 'Renamed project']],
            'api_project_archive' => ['POST', "/api/projects/$project/archive", null],
            'api_project_restore' => ['POST', "/api/projects/$project/restore", null],
            'api_project_set_favourite' => ['PUT', "/api/projects/$project/favourite", ['isFavourite' => true]],
            'api_project_presence_heartbeat' => ['POST', "/api/projects/$project/presence/heartbeat", null],
            'api_project_member_add' => ['POST', "/api/projects/$project/members", ['userId' => $candidateId, 'role' => 'member']],
            'api_project_member_change_role' => ['PUT', "/api/projects/$project/members/$otherId", ['role' => 'admin']],
            'api_project_member_remove' => ['DELETE', "/api/projects/$project/members/$otherId", null],
            'api_column_delete' => ['DELETE', "/api/columns/$otherColumn", null],
            'api_column_cards_purge' => ['DELETE', "/api/columns/{$fx['stickerColumnId']}/cards", null],
            'api_label_delete' => ['DELETE', "/api/labels/$label", null],

            'api_card_update' => ['PUT', "/api/cards/$card", ['title' => 'Edited card', 'description' => '']],
            'api_card_archive' => ['DELETE', "/api/cards/$card", null],
            'api_card_restore' => ['POST', "/api/cards/$card/restore", null],
            'api_card_publish' => ['POST', "/api/cards/{$fx['draftCardId']}/publish", null],
            'api_card_delete' => ['DELETE', "/api/cards/{$fx['archivedCardId']}/permanent", null],

            'api_card_comment_update' => ['PUT', "/api/comments/$comment", ['body' => 'Edited comment']],
            'api_card_comment_delete' => ['DELETE', "/api/comments/$comment", null],

            'api_news_list' => ['GET', '/api/news', null],
            'api_news_create' => ['POST', '/api/news', ['body' => 'Created news']],
            'api_news_update' => ['PUT', "/api/news/{$fx['newsPostId']}", ['body' => 'Edited news']],
            'api_news_delete' => ['DELETE', "/api/news/{$fx['newsPostId']}", null],

            'api_wiki_articles_list' => ['GET', '/api/wiki/articles?q=acl', null],
            'api_wiki_article_get' => ['GET', "/api/wiki/articles/{$fx['wikiSlug']}", null],
            'api_wiki_article_save' => ['PUT', "/api/wiki/articles/{$fx['wikiSlug']}", ['title' => 'ACL guide', 'content' => 'Updated wiki body', 'expectedHash' => $fx['wikiExpectedHash']]],
            'api_wiki_slugify' => ['GET', '/api/wiki/slugify?title=ACL+guide', null],
            'api_wiki_suggest' => ['GET', '/api/wiki/suggest?q=acl', null],

            'api_project_delete' => ['DELETE', "/api/projects/$project", null],

            'api_users_list' => ['GET', '/api/users', null],
            'api_user_create' => ['POST', '/api/users', ['email' => 'created@acl.test', 'password' => 'secret123', 'displayName' => 'Created']],
            'api_user_confirm' => ['POST', "/api/users/$candidateId/confirm", null],
            'api_user_promote_news_maker' => ['POST', "/api/users/$candidateId/news-maker", null],
            'api_user_demote_news_maker' => ['DELETE', "/api/users/$candidateId/news-maker", null],
            'api_user_delete' => ['DELETE', "/api/users/$candidateId", null],
            'api_user_purge' => ['POST', "/api/users/$purgeTargetId/purge", null],
            'api_user_role_update' => ['PUT', "/api/users/$candidateId/role", ['role' => 'ROLE_MODERATOR']],
        ];
    }
}
