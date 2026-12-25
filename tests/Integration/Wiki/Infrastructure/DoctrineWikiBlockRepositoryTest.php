<?php

declare(strict_types=1);

namespace App\Tests\Integration\Wiki\Infrastructure;

use App\Tests\Integration\DatabaseTestCase;
use App\Wiki\Domain\Entity\WikiBlock;
use App\Wiki\Domain\Repository\WikiBlockRepository;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class DoctrineWikiBlockRepositoryTest extends DatabaseTestCase
{
    private WikiBlockRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = $this->repo(WikiBlockRepository::class);
    }

    public function testSaveAndFindByArticleId(): void
    {
        $articleId = Uuid::uuid4();
        $otherArticleId = Uuid::uuid4();
        $this->saveBlock($articleId, 'second-block', 'Second preview');
        $this->saveBlock($articleId, 'first-block', 'First preview');
        $this->saveBlock($otherArticleId, 'other-block', 'Other preview');

        $blocks = $this->repo->findByArticleId($articleId);

        self::assertSame(['first-block', 'second-block'], $this->blockIdsOf($blocks));
        self::assertSame(['First preview', 'Second preview'], array_map(
            static fn(WikiBlock $block): string => $block->previewText(),
            $blocks,
        ));
        self::assertTrue($blocks[0]->articleId()->equals($articleId));
    }

    public function testSearchByArticleMatchesBlockIdAndPreviewCaseInsensitively(): void
    {
        $articleId = Uuid::uuid4();
        $otherArticleId = Uuid::uuid4();
        $this->saveBlock($articleId, 'deploy-notes', 'How to roll out');
        $this->saveBlock($articleId, 'retry-policy', 'DEPLOY backoff rules');
        $this->saveBlock($articleId, 'misc', 'Unrelated text');
        $this->saveBlock($otherArticleId, 'deploy-other', 'Other article deploy');

        $search = fn(string $q): array => $this->blockIdsOf($this->repo->searchByArticle($articleId, $q));

        self::assertSame(['deploy-notes', 'retry-policy'], $search('deploy'));
        self::assertSame(['retry-policy'], $search('backoff'));
        self::assertSame(['deploy-notes', 'misc', 'retry-policy'], $search(''));
        self::assertSame([], $search('missing'));
    }

    public function testDeleteByArticleIdRemovesOnlyThatArticlesBlocks(): void
    {
        $articleId = Uuid::uuid4();
        $otherArticleId = Uuid::uuid4();
        $this->saveBlock($articleId, 'one-block', 'One');
        $this->saveBlock($articleId, 'two-block', 'Two');
        $this->saveBlock($otherArticleId, 'three-block', 'Three');

        $this->repo->deleteByArticleId($articleId);
        $this->em()->clear();

        self::assertSame([], $this->repo->findByArticleId($articleId));
        self::assertSame(['three-block'], $this->blockIdsOf($this->repo->findByArticleId($otherArticleId)));
    }

    private function saveBlock(UuidInterface $articleId, string $blockId, string $previewText): void
    {
        $this->repo->save(WikiBlock::create(Uuid::uuid4(), $articleId, $blockId, $previewText));
        $this->em()->flush();
        $this->em()->clear();
    }

    /**
     * @param list<WikiBlock> $blocks
     *
     * @return list<string>
     */
    private function blockIdsOf(array $blocks): array
    {
        return array_map(static fn(WikiBlock $block): string => $block->blockId(), $blocks);
    }
}
