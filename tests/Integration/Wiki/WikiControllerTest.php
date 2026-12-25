<?php

declare(strict_types=1);

namespace App\Tests\Integration\Wiki;

use App\Shared\Application\Storage\FileStorage;
use App\Shared\Infrastructure\Security\SecurityUser;
use App\Tests\Integration\DatabaseTestCase;
use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;
use App\Wiki\Domain\Port\WikiPageStorage;
use Ramsey\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class WikiControllerTest extends DatabaseTestCase
{
    private KernelBrowser $client;
    private FileStorage $files;
    private WikiPageStorage $pages;

    /** @var list<string> */
    private array $createdSlugs = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->prepareDatabase();
        $this->files = self::getContainer()->get(FileStorage::class);
        $this->pages = self::getContainer()->get(WikiPageStorage::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdSlugs as $slug) {
            $this->files->delete('wiki/' . $slug . '.md');
        }

        parent::tearDown();
    }

    public function testSaveThenGetThenUpdateThenStaleHashConflictThenForbidden(): void
    {
        $users = $this->seedUsers();
        $this->createdSlugs[] = 'getting-started';

        $firstFile = "# Getting Started\n\nHello [[other]]\n";
        $this->client->loginUser(SecurityUser::fromUser($users['editor']));
        $this->putArticle('getting-started', [
            'title' => 'Getting Started',
            'content' => 'Hello [[other]]',
            'expectedHash' => '',
        ]);

        self::assertSame(201, $this->client->getResponse()->getStatusCode());
        $created = $this->decodeResponse();
        self::assertSame('getting-started', $created['slug']);
        self::assertSame('Getting Started', $created['title']);
        self::assertSame('Hello [[other]]', $created['content']);
        self::assertSame(hash('xxh3', $firstFile), $created['contentHash']);
        self::assertSame([], $created['backlinks']);
        self::assertSame(['other' => false], $created['resolvedTargets']);
        self::assertSame($firstFile, $this->pages->read('getting-started'));

        $this->client->loginUser(SecurityUser::fromUser($users['plain']));
        $this->client->request('GET', '/api/wiki/articles/getting-started', [], [], [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        $fetched = $this->decodeResponse();
        self::assertSame(
            [...$created, 'createdAt' => null, 'updatedAt' => null],
            [...$fetched, 'createdAt' => null, 'updatedAt' => null],
        );
        self::assertSame(
            (new \DateTimeImmutable($created['createdAt']))->format('U.u'),
            (new \DateTimeImmutable($fetched['createdAt']))->format('U.u'),
        );
        self::assertSame(
            (new \DateTimeImmutable($created['updatedAt']))->format('U.u'),
            (new \DateTimeImmutable($fetched['updatedAt']))->format('U.u'),
        );

        $secondFile = "# Getting Started Again\n\nUpdated body\n";
        $this->client->loginUser(SecurityUser::fromUser($users['editor']));
        $this->putArticle('getting-started', [
            'title' => 'Getting Started Again',
            'content' => 'Updated body',
            'expectedHash' => $created['contentHash'],
        ]);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        $updated = $this->decodeResponse();
        self::assertSame('Getting Started Again', $updated['title']);
        self::assertSame(hash('xxh3', $secondFile), $updated['contentHash']);
        self::assertSame($secondFile, $this->pages->read('getting-started'));

        $this->putArticle('getting-started', [
            'title' => 'Stale Edit',
            'content' => 'Stale body',
            'expectedHash' => $created['contentHash'],
        ]);

        self::assertSame(409, $this->client->getResponse()->getStatusCode());
        self::assertSame($secondFile, $this->pages->read('getting-started'));

        $this->client->loginUser(SecurityUser::fromUser($users['plain']));
        $this->putArticle('getting-started', [
            'title' => 'Forbidden Edit',
            'content' => 'Forbidden body',
            'expectedHash' => $updated['contentHash'],
        ]);

        self::assertSame(403, $this->client->getResponse()->getStatusCode());
        self::assertSame($secondFile, $this->pages->read('getting-started'));
    }

    public function testEmptyResolvedTargetsSerializesAsJsonObject(): void
    {
        $users = $this->seedUsers();
        $this->createdSlugs[] = 'plain-page';

        $this->client->loginUser(SecurityUser::fromUser($users['newsMaker']));
        $this->putArticle('plain-page', [
            'title' => 'Plain Page',
            'content' => 'Just text',
            'expectedHash' => '',
        ]);

        self::assertSame(201, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString(
            '"resolvedTargets":{}',
            (string) $this->client->getResponse()->getContent(),
        );

        $this->client->request('GET', '/api/wiki/articles/plain-page', [], [], [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString(
            '"resolvedTargets":{}',
            (string) $this->client->getResponse()->getContent(),
        );
    }

    public function testMissingArticleReturnsNotFound(): void
    {
        $users = $this->seedUsers();

        $this->client->loginUser(SecurityUser::fromUser($users['plain']));
        $this->client->request('GET', '/api/wiki/articles/missing-page', [], [], [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        self::assertSame(404, $this->client->getResponse()->getStatusCode());
    }

    /**
     * @return array{editor: User, newsMaker: User, plain: User}
     */
    private function seedUsers(): array
    {
        $users = $this->repo(UserRepository::class);

        $editor = User::create(Uuid::uuid4(), 'editor@wiki.test', 'hash', 'Editor');
        $editor->promoteToGlobalAdmin();
        $editor->confirmAccount();

        $newsMaker = User::create(Uuid::uuid4(), 'news@wiki.test', 'hash', 'News');
        $newsMaker->promoteToNewsMaker();
        $newsMaker->confirmAccount();

        $plain = User::create(Uuid::uuid4(), 'plain@wiki.test', 'hash', 'Plain');
        $plain->confirmAccount();

        $users->save($editor);
        $users->save($newsMaker);
        $users->save($plain);
        $this->em()->flush();

        return [
            'editor' => $editor,
            'newsMaker' => $newsMaker,
            'plain' => $plain,
        ];
    }

    /**
     * @param array<string, mixed> $body
     */
    private function putArticle(string $slug, array $body): void
    {
        $this->client->request(
            'PUT',
            '/api/wiki/articles/' . $slug,
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_SEC_FETCH_SITE' => 'same-origin',
            ],
            json_encode($body, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeResponse(): array
    {
        return json_decode(
            (string) $this->client->getResponse()->getContent(),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
    }
}
