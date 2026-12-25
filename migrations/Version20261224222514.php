<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Trimmed from the auto-generated diff: the diff also wanted to drop every manual FK
 * constraint and revert the cards.is_draft default (pre-existing drift — see
 * docs/plans/fk-policy.md).
 */
final class Version20261224222514 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add wiki_articles, wiki_blocks and wiki_links tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE wiki_articles (id UUID NOT NULL, slug VARCHAR(100) NOT NULL, title VARCHAR(200) NOT NULL, content_hash VARCHAR(32) NOT NULL, created_at TIMESTAMP(6) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(6) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))'
        );
        $this->addSql('CREATE UNIQUE INDEX UNIQ_541B34A7989D9B62 ON wiki_articles (slug)');
        $this->addSql('CREATE TABLE wiki_blocks (id UUID NOT NULL, article_id UUID NOT NULL, block_id VARCHAR(32) NOT NULL, preview_text VARCHAR(160) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_wiki_blocks_article_block ON wiki_blocks (article_id, block_id)');
        $this->addSql('CREATE TABLE wiki_links (id UUID NOT NULL, article_id UUID NOT NULL, target_slug VARCHAR(100) DEFAULT NULL, target_block_id VARCHAR(32) DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_wiki_links_article_id ON wiki_links (article_id)');
        $this->addSql('CREATE INDEX idx_wiki_links_target_slug ON wiki_links (target_slug)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE wiki_articles');
        $this->addSql('DROP TABLE wiki_blocks');
        $this->addSql('DROP TABLE wiki_links');
    }
}
