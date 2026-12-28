<?php

declare(strict_types=1);

namespace App\Mcp\Infrastructure\Tool;

use App\Wiki\Application\Message\Query\GetWikiArticleQuery;
use App\Wiki\Application\Message\Query\ListWikiArticlesQuery;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Read-only access to the wiki: the same queries as the wiki pages of the site, so any
 * signed-in user may read. Writing to the wiki is not available through MCP.
 */
final class WikiTools
{
    public function __construct(
        private McpToolRunner $runner,
        #[Autowire('%frontend_url%')]
        private string $frontendUrl,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'list_wiki_articles',
        description: 'List the wiki articles (slug, title, last update), optionally filtered by a search string in the title. Read the text with get_wiki_article. The wiki is read-only here.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    public function listWikiArticles(
        #[Schema(description: 'Search in titles; omit for all articles', maxLength: 100)]
        string $q = '',
    ): array {
        /** @var list<array{slug: string, title: string, updatedAt: string}> $articles */
        $articles = $this->runner->query(new ListWikiArticlesQuery($q));

        return [
            'articles' => array_map(fn(array $article): array => $article + [
                'url' => $this->articleUrl($article['slug']),
            ], $articles),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'get_wiki_article',
        description: 'Get one wiki article by slug (from list_wiki_articles): title, markdown text, dates and the articles that link to it (backlinks). The wiki is read-only here.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    public function getWikiArticle(
        #[Schema(description: 'Article slug from list_wiki_articles, e.g. kak-ustroena-viki')]
        string $slug,
    ): array {
        /** @var array{slug: string, title: string, content: string, createdAt: string, updatedAt: string, backlinks: list<array<string, mixed>>} $article */
        $article = $this->runner->query(new GetWikiArticleQuery($slug));

        return [
            'article' => [
                'slug' => $article['slug'],
                'title' => $article['title'],
                'content' => $article['content'],
                'createdAt' => $article['createdAt'],
                'updatedAt' => $article['updatedAt'],
                'backlinks' => $article['backlinks'],
                'url' => $this->articleUrl($article['slug']),
            ],
        ];
    }

    private function articleUrl(string $slug): string
    {
        return rtrim($this->frontendUrl, '/') . '/wiki/' . $slug;
    }
}
