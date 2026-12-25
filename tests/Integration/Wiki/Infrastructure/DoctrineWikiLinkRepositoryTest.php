<?php

declare(strict_types=1);

namespace App\Tests\Integration\Wiki\Infrastructure;

use App\Tests\Integration\DatabaseTestCase;
use App\Wiki\Domain\Entity\WikiArticle;
use App\Wiki\Domain\Entity\WikiLink;
use App\Wiki\Domain\Repository\WikiArticleRepository;
use App\Wiki\Domain\Repository\WikiLinkRepository;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class DoctrineWikiLinkRepositoryTest extends DatabaseTestCase
{
    private WikiLinkRepository $repo;
    private WikiArticleRepository $articles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = $this->repo(WikiLinkRepository::class);
        $this->articles = $this->repo(WikiArticleRepository::class);
    }

    public function testSaveAndFindByArticleId(): void
    {
        $articleId = Uuid::uuid4();
        $otherArticleId = Uuid::uuid4();
        $this->saveLink($articleId, 'target-page', null);
        $this->saveLink($articleId, 'other-page', 'block-1');
        $this->saveLink($articleId, null, 'local-block');
        $this->saveLink($otherArticleId, 'target-page', null);

        $keys = array_map(
            static fn(WikiLink $link): string => $link->targetKey(),
            $this->repo->findByArticleId($articleId),
        );

        self::assertEqualsCanonicalizing(['target-page', 'other-page#block-1', '#local-block'], $keys);
    }

    public function testFindBacklinksReturnsDistinctSourceArticlesIncludingBlockTargets(): void
    {
        $alpha = $this->saveArticle('alpha', 'Alpha');
        $beta = $this->saveArticle('beta', 'Beta');
        $gamma = $this->saveArticle('gamma', 'Gamma');

        $this->saveLink($alpha->id(), 'beta', null);
        $this->saveLink($alpha->id(), 'beta', 'section-1');
        $this->saveLink($alpha->id(), null, 'same-page');
        $this->saveLink($gamma->id(), 'beta', null);
        $this->saveLink($beta->id(), 'gamma', null);

        $backlinks = $this->repo->findBacklinks('beta');

        self::assertSame(['alpha', 'gamma'], array_map(
            static fn(WikiArticle $article): string => $article->slug(),
            $backlinks,
        ));
    }

    public function testDeleteByArticleIdRemovesOnlyThatArticlesLinks(): void
    {
        $alpha = $this->saveArticle('alpha', 'Alpha');
        $beta = $this->saveArticle('beta', 'Beta');
        $this->saveLink($alpha->id(), 'beta', null);
        $this->saveLink($beta->id(), 'gamma', null);

        $this->repo->deleteByArticleId($alpha->id());
        $this->em()->clear();

        self::assertSame([], $this->repo->findByArticleId($alpha->id()));
        self::assertCount(1, $this->repo->findByArticleId($beta->id()));
        self::assertSame([], $this->repo->findBacklinks('beta'));
        self::assertCount(1, $this->repo->findBacklinks('gamma'));
    }

    private function saveArticle(string $slug, string $title): WikiArticle
    {
        $article = WikiArticle::create(Uuid::uuid4(), $slug, $title, '0123456789abcdef');
        $this->articles->save($article);
        $this->em()->flush();
        $this->em()->clear();

        return $article;
    }

    private function saveLink(UuidInterface $articleId, ?string $targetSlug, ?string $targetBlockId): void
    {
        $this->repo->save(WikiLink::create(Uuid::uuid4(), $articleId, $targetSlug, $targetBlockId));
        $this->em()->flush();
        $this->em()->clear();
    }
}
