<?php

declare(strict_types=1);

namespace App\Tests\Integration\Wiki\Infrastructure;

use App\Tests\Integration\DatabaseTestCase;
use App\Wiki\Domain\Entity\WikiArticle;
use App\Wiki\Domain\Repository\WikiArticleRepository;
use Ramsey\Uuid\Uuid;

final class DoctrineWikiArticleRepositoryTest extends DatabaseTestCase
{
    private const string HASH_A = '0123456789abcdef';
    private const string HASH_B = 'fedcba9876543210';

    private WikiArticleRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = $this->repo(WikiArticleRepository::class);
    }

    public function testSaveFindReviseAndRemove(): void
    {
        $article = WikiArticle::create(Uuid::uuid4(), 'getting-started', 'Getting Started', self::HASH_A);
        $this->repo->save($article);
        $this->em()->flush();
        $this->em()->clear();

        $loaded = $this->repo->findBySlug('getting-started');
        self::assertNotNull($loaded);
        self::assertSame('Getting Started', $loaded->title());
        self::assertSame(self::HASH_A, $loaded->contentHash());
        self::assertTrue($this->repo->existsBySlug('getting-started'));
        self::assertFalse($this->repo->existsBySlug('missing'));
        self::assertNull($this->repo->findBySlug('missing'));

        $loaded->revise(self::HASH_A, 'Getting Started Guide', self::HASH_B);
        $this->repo->save($loaded);
        $this->em()->flush();
        $this->em()->clear();

        $revised = $this->repo->findBySlug('getting-started');
        self::assertNotNull($revised);
        self::assertSame('Getting Started Guide', $revised->title());
        self::assertSame(self::HASH_B, $revised->contentHash());

        $this->repo->remove($revised);
        $this->em()->flush();
        $this->em()->clear();

        self::assertNull($this->repo->findBySlug('getting-started'));
        self::assertFalse($this->repo->existsBySlug('getting-started'));
    }

    public function testFindAllOrdersByTitleAndTieBreaksBySlug(): void
    {
        $this->saveArticle('zeta', 'Zeta');
        $this->saveArticle('beta', 'Beta');
        $this->saveArticle('alpha', 'Alpha');
        $this->saveArticle('beta-two', 'Beta');

        self::assertSame(
            ['alpha', 'beta', 'beta-two', 'zeta'],
            $this->slugsOf($this->repo->findAll()),
        );
        self::assertSame(
            ['alpha', 'beta', 'beta-two', 'zeta'],
            $this->slugsOf($this->repo->findAll('')),
        );
        self::assertSame(
            ['alpha', 'beta', 'beta-two', 'zeta'],
            $this->slugsOf($this->repo->findAll('  ')),
        );
    }

    public function testFindAllFiltersBySlugOrTitleCaseInsensitively(): void
    {
        $this->saveArticle('deploy-guide', 'Deploy Guide');
        $this->saveArticle('recipe', 'Cooking hints');
        $this->saveArticle('other', 'Deploy checklist');

        self::assertEqualsCanonicalizing(['deploy-guide', 'other'], $this->slugsOf($this->repo->findAll('DEPLOY')));
    }

    public function testFindAllTreatsLikeWildcardsLiterally(): void
    {
        $this->saveArticle('percent', '100% done');
        $this->saveArticle('plain', '1000 done');
        $this->saveArticle('under', 'snake_case');

        self::assertSame(['percent'], $this->slugsOf($this->repo->findAll('%')));
        self::assertSame(['under'], $this->slugsOf($this->repo->findAll('_')));
    }

    public function testFindExistingSlugsReturnsOnlyExistingSlugs(): void
    {
        $this->saveArticle('one', 'One');
        $this->saveArticle('two', 'Two');

        self::assertSame(['one', 'two'], $this->repo->findExistingSlugs(['two', 'missing', 'one']));
        self::assertSame([], $this->repo->findExistingSlugs(['missing', 'absent']));
        self::assertSame([], $this->repo->findExistingSlugs([]));
    }

    private function saveArticle(string $slug, string $title): void
    {
        $this->repo->save(WikiArticle::create(Uuid::uuid4(), $slug, $title, self::HASH_A));
        $this->em()->flush();
        $this->em()->clear();
    }

    /**
     * @param list<WikiArticle> $articles
     *
     * @return list<string>
     */
    private function slugsOf(array $articles): array
    {
        return array_map(static fn(WikiArticle $article): string => $article->slug(), $articles);
    }
}
