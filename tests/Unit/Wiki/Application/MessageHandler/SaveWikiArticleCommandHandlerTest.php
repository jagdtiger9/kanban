<?php

declare(strict_types=1);

namespace App\Tests\Unit\Wiki\Application\MessageHandler;

use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;
use App\Wiki\Application\Message\Command\SaveWikiArticleCommand;
use App\Wiki\Application\MessageHandler\SaveWikiArticleCommandHandler;
use App\Wiki\Application\Service\WikiArticleView;
use App\Wiki\Application\Service\WikiGuard;
use App\Wiki\Domain\Entity\WikiArticle;
use App\Wiki\Domain\Entity\WikiBlock;
use App\Wiki\Domain\Entity\WikiLink;
use App\Wiki\Domain\Exception\InvalidWikiContentException;
use App\Wiki\Domain\Exception\WikiEditConflictException;
use App\Wiki\Domain\Exception\WikiForbiddenException;
use App\Wiki\Domain\Port\WikiPageStorage;
use App\Wiki\Domain\Repository\WikiArticleRepository;
use App\Wiki\Domain\Repository\WikiBlockRepository;
use App\Wiki\Domain\Repository\WikiLinkRepository;
use App\Wiki\Domain\Service\WikiContentParser;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class SaveWikiArticleCommandHandlerTest extends TestCase
{
    private function admin(): User
    {
        $admin = User::create(Uuid::uuid4(), 'admin@example.com', 'hash', 'Admin');
        $admin->promoteToGlobalAdmin();

        return $admin;
    }

    private function handler(
        WikiArticleRepository $articles,
        WikiBlockRepository $blocks,
        WikiLinkRepository $links,
        WikiPageStorage $storage,
        UserRepository $users,
    ): SaveWikiArticleCommandHandler {
        return new SaveWikiArticleCommandHandler(
            $articles,
            $blocks,
            $links,
            $storage,
            new WikiContentParser(),
            new WikiGuard($users),
            new WikiArticleView($articles, $blocks, $links),
        );
    }

    public function testCreatesArticleWritingFileBeforeIndex(): void
    {
        $admin = $this->admin();
        $users = $this->createMock(UserRepository::class);
        $users->method('findById')->willReturn($admin);

        $order = [];
        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->expects(self::once())->method('findBySlug')->with('my-page')->willReturn(null);
        $articles->expects(self::once())->method('findExistingSlugs')->with(['other'])->willReturn(['other']);
        $savedArticle = null;
        $articles->expects(self::once())->method('save')->willReturnCallback(
            static function (WikiArticle $article) use (&$savedArticle, &$order): void {
                $savedArticle = $article;
                $order[] = 'article';
            },
        );

        $blocks = $this->createMock(WikiBlockRepository::class);
        $blocks->expects(self::never())->method('deleteByArticleId');
        $savedBlocks = [];
        $blocks->expects(self::once())->method('save')->willReturnCallback(
            static function (WikiBlock $block) use (&$savedBlocks, &$order): void {
                $savedBlocks[] = $block;
                $order[] = 'block';
            },
        );

        $links = $this->createMock(WikiLinkRepository::class);
        $links->expects(self::never())->method('deleteByArticleId');
        $savedLinks = [];
        $links->expects(self::once())->method('save')->willReturnCallback(
            static function (WikiLink $link) use (&$savedLinks, &$order): void {
                $savedLinks[] = $link;
                $order[] = 'link';
            },
        );
        $links->expects(self::once())->method('findBacklinks')->with('my-page')->willReturn([]);

        $expectedFile = "# My Page\n\nHello [[other]]\n\nSome body ^intro\n";
        $storage = $this->createMock(WikiPageStorage::class);
        $storage->expects(self::once())->method('write')->with('my-page', $expectedFile)->willReturnCallback(
            static function (string $slug, string $contents) use (&$order): void {
                $order[] = 'storage';
            },
        );

        $result = $this->handler($articles, $blocks, $links, $storage, $users)->__invoke(
            new SaveWikiArticleCommand(
                'my-page',
                'My Page',
                "Hello [[other]]\n\nSome body ^intro\n",
                '',
                (string) $admin->id(),
            ),
        );

        self::assertTrue($result['created']);
        self::assertSame(['storage', 'article', 'block', 'link'], $order);
        self::assertInstanceOf(WikiArticle::class, $savedArticle);
        self::assertSame('my-page', $savedArticle->slug());
        self::assertSame('My Page', $savedArticle->title());
        self::assertSame(hash('xxh3', $expectedFile), $savedArticle->contentHash());
        self::assertCount(1, $savedBlocks);
        self::assertTrue($savedBlocks[0]->articleId()->equals($savedArticle->id()));
        self::assertSame('intro', $savedBlocks[0]->blockId());
        self::assertSame('Some body', $savedBlocks[0]->previewText());
        self::assertCount(1, $savedLinks);
        self::assertTrue($savedLinks[0]->articleId()->equals($savedArticle->id()));
        self::assertSame('other', $savedLinks[0]->targetSlug());
        self::assertNull($savedLinks[0]->targetBlockId());
        self::assertSame([
            'slug' => 'my-page',
            'title' => 'My Page',
            'content' => "Hello [[other]]\n\nSome body ^intro",
            'contentHash' => hash('xxh3', $expectedFile),
            'createdAt' => $savedArticle->createdAt()->format(\DateTimeInterface::ATOM),
            'updatedAt' => $savedArticle->updatedAt()->format(\DateTimeInterface::ATOM),
            'backlinks' => [],
            'resolvedTargets' => ['other' => true],
        ], $result['article']);
    }

    public function testUpdatesExistingArticleReplacingIndexedChildren(): void
    {
        $admin = $this->admin();
        $users = $this->createMock(UserRepository::class);
        $users->method('findById')->willReturn($admin);

        $existing = WikiArticle::create(
            Uuid::uuid4(),
            'my-page',
            'Old Title',
            hash('xxh3', "# Old Title\n\nOld body\n"),
        );

        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->method('findBySlug')->with('my-page')->willReturn($existing);
        $articles->method('findExistingSlugs')->with(['other'])->willReturn([]);
        $articles->expects(self::once())->method('save')->with($existing);

        $blocks = $this->createMock(WikiBlockRepository::class);
        $blocks->expects(self::once())->method('deleteByArticleId')->with($existing->id());
        $savedBlocks = [];
        $blocks->expects(self::once())->method('save')->willReturnCallback(
            static function (WikiBlock $block) use (&$savedBlocks): void {
                $savedBlocks[] = $block;
            },
        );

        $links = $this->createMock(WikiLinkRepository::class);
        $links->expects(self::once())->method('deleteByArticleId')->with($existing->id());
        $savedLinks = [];
        $links->expects(self::once())->method('save')->willReturnCallback(
            static function (WikiLink $link) use (&$savedLinks): void {
                $savedLinks[] = $link;
            },
        );
        $links->expects(self::once())->method('findBacklinks')->with('my-page')->willReturn([]);

        $expectedFile = "# New Title\n\nNew body [[other]]\n\nText ^intro\n";
        $storage = $this->createMock(WikiPageStorage::class);
        $storage->expects(self::once())->method('write')->with('my-page', $expectedFile);

        $result = $this->handler($articles, $blocks, $links, $storage, $users)->__invoke(
            new SaveWikiArticleCommand(
                'my-page',
                'New Title',
                "New body [[other]]\n\nText ^intro\n",
                $existing->contentHash(),
                (string) $admin->id(),
            ),
        );

        self::assertFalse($result['created']);
        self::assertSame('New Title', $existing->title());
        self::assertSame(hash('xxh3', $expectedFile), $existing->contentHash());
        self::assertCount(1, $savedBlocks);
        self::assertTrue($savedBlocks[0]->articleId()->equals($existing->id()));
        self::assertSame('intro', $savedBlocks[0]->blockId());
        self::assertSame('Text', $savedBlocks[0]->previewText());
        self::assertCount(1, $savedLinks);
        self::assertTrue($savedLinks[0]->articleId()->equals($existing->id()));
        self::assertSame('other', $savedLinks[0]->targetSlug());
        self::assertNull($savedLinks[0]->targetBlockId());
        self::assertSame([
            'slug' => 'my-page',
            'title' => 'New Title',
            'content' => "New body [[other]]\n\nText ^intro",
            'contentHash' => hash('xxh3', $expectedFile),
            'createdAt' => $existing->createdAt()->format(\DateTimeInterface::ATOM),
            'updatedAt' => $existing->updatedAt()->format(\DateTimeInterface::ATOM),
            'backlinks' => [],
            'resolvedTargets' => ['other' => false],
        ], $result['article']);
    }

    public function testStaleExpectedHashConflictsBeforeWritingFile(): void
    {
        $admin = $this->admin();
        $users = $this->createMock(UserRepository::class);
        $users->method('findById')->willReturn($admin);

        $existing = WikiArticle::create(
            Uuid::uuid4(),
            'my-page',
            'Old Title',
            hash('xxh3', "# Old Title\n\nOld body\n"),
        );

        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->method('findBySlug')->willReturn($existing);
        $articles->expects(self::never())->method('save');

        $blocks = $this->createMock(WikiBlockRepository::class);
        $blocks->expects(self::never())->method('deleteByArticleId');
        $blocks->expects(self::never())->method('save');

        $links = $this->createMock(WikiLinkRepository::class);
        $links->expects(self::never())->method('deleteByArticleId');
        $links->expects(self::never())->method('save');

        $storage = $this->createMock(WikiPageStorage::class);
        $storage->expects(self::never())->method('write');

        $this->expectException(WikiEditConflictException::class);
        $this->handler($articles, $blocks, $links, $storage, $users)->__invoke(
            new SaveWikiArticleCommand('my-page', 'New Title', 'New body', hash('xxh3', 'stale'), (string) $admin->id()),
        );
    }

    public function testExistingArticleWithEmptyExpectedHashConflicts(): void
    {
        $admin = $this->admin();
        $users = $this->createMock(UserRepository::class);
        $users->method('findById')->willReturn($admin);

        $existing = WikiArticle::create(
            Uuid::uuid4(),
            'my-page',
            'Old Title',
            hash('xxh3', "# Old Title\n\nOld body\n"),
        );

        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->method('findBySlug')->willReturn($existing);
        $articles->expects(self::never())->method('save');

        $blocks = $this->createMock(WikiBlockRepository::class);
        $links = $this->createMock(WikiLinkRepository::class);
        $storage = $this->createMock(WikiPageStorage::class);
        $storage->expects(self::never())->method('write');

        $this->expectException(WikiEditConflictException::class);
        $this->handler($articles, $blocks, $links, $storage, $users)->__invoke(
            new SaveWikiArticleCommand('my-page', 'New Title', 'New body', '', (string) $admin->id()),
        );
    }

    public function testCreateWithNonEmptyExpectedHashConflicts(): void
    {
        $admin = $this->admin();
        $users = $this->createMock(UserRepository::class);
        $users->method('findById')->willReturn($admin);

        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->method('findBySlug')->willReturn(null);
        $articles->expects(self::never())->method('save');

        $blocks = $this->createMock(WikiBlockRepository::class);
        $links = $this->createMock(WikiLinkRepository::class);
        $storage = $this->createMock(WikiPageStorage::class);
        $storage->expects(self::never())->method('write');

        $this->expectException(WikiEditConflictException::class);
        $this->handler($articles, $blocks, $links, $storage, $users)->__invoke(
            new SaveWikiArticleCommand(
                'my-page',
                'My Page',
                'Body',
                hash('xxh3', 'seed'),
                (string) $admin->id(),
            ),
        );
    }

    public function testNonEditorIsForbidden(): void
    {
        $user = User::create(Uuid::uuid4(), 'user@example.com', 'hash', 'User');
        $users = $this->createMock(UserRepository::class);
        $users->method('findById')->willReturn($user);

        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->expects(self::never())->method('findBySlug');
        $articles->expects(self::never())->method('save');

        $blocks = $this->createMock(WikiBlockRepository::class);
        $links = $this->createMock(WikiLinkRepository::class);
        $storage = $this->createMock(WikiPageStorage::class);
        $storage->expects(self::never())->method('write');

        $this->expectException(WikiForbiddenException::class);
        $this->handler($articles, $blocks, $links, $storage, $users)->__invoke(
            new SaveWikiArticleCommand('my-page', 'My Page', 'Body', '', (string) $user->id()),
        );
    }

    public function testStorageFailureLeavesIndexUntouched(): void
    {
        $admin = $this->admin();
        $users = $this->createMock(UserRepository::class);
        $users->method('findById')->willReturn($admin);

        $existing = WikiArticle::create(
            Uuid::uuid4(),
            'my-page',
            'Old Title',
            hash('xxh3', "# Old Title\n\nOld body\n"),
        );

        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->method('findBySlug')->willReturn($existing);
        $articles->expects(self::never())->method('save');

        $blocks = $this->createMock(WikiBlockRepository::class);
        $blocks->expects(self::never())->method('deleteByArticleId');
        $blocks->expects(self::never())->method('save');

        $links = $this->createMock(WikiLinkRepository::class);
        $links->expects(self::never())->method('deleteByArticleId');
        $links->expects(self::never())->method('save');

        $storage = $this->createMock(WikiPageStorage::class);
        $storage->expects(self::once())
            ->method('write')
            ->willThrowException(new \RuntimeException('disk full'));

        $this->expectException(\RuntimeException::class);
        $this->handler($articles, $blocks, $links, $storage, $users)->__invoke(
            new SaveWikiArticleCommand(
                'my-page',
                'New Title',
                'New body',
                $existing->contentHash(),
                (string) $admin->id(),
            ),
        );
    }

    public function testDuplicateBlockIdsRejectedBeforeWritingFile(): void
    {
        $admin = $this->admin();
        $users = $this->createMock(UserRepository::class);
        $users->method('findById')->willReturn($admin);

        $articles = $this->createMock(WikiArticleRepository::class);
        $articles->expects(self::never())->method('findBySlug');
        $articles->expects(self::never())->method('save');

        $blocks = $this->createMock(WikiBlockRepository::class);
        $links = $this->createMock(WikiLinkRepository::class);
        $storage = $this->createMock(WikiPageStorage::class);
        $storage->expects(self::never())->method('write');

        $this->expectException(InvalidWikiContentException::class);
        $this->handler($articles, $blocks, $links, $storage, $users)->__invoke(
            new SaveWikiArticleCommand(
                'my-page',
                'My Page',
                "First ^same\n\nSecond ^same",
                '',
                (string) $admin->id(),
            ),
        );
    }
}
