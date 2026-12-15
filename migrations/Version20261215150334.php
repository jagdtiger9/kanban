<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Hand-authored per docs/plans/fk-policy.md: a generated diff would want to drop every
 * FK in the schema (entities map user references as scalar columns). Instead the three
 * RESTRICT FKs on content-author columns become ON DELETE SET NULL — the same pattern
 * as executor/completed_by/actor — and the columns become nullable, so a purged user's
 * row can be removed while the content survives with a null author.
 * See docs/plans/user-deletion.md (phase 2).
 */
final class Version20261215150334 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Make content-author columns nullable (SET NULL FKs) for user purge';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE cards ALTER creator_id DROP NOT NULL');
        $this->addSql('ALTER TABLE comments ALTER author_id DROP NOT NULL');
        $this->addSql('ALTER TABLE news_posts ALTER author_id DROP NOT NULL');
        $this->addSql('ALTER TABLE board_attachments ALTER uploader_id DROP NOT NULL');

        $this->addSql('ALTER TABLE cards DROP CONSTRAINT fk_cards_creator');
        $this->addSql('ALTER TABLE cards ADD CONSTRAINT FK_CARDS_CREATOR FOREIGN KEY (creator_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE');

        $this->addSql('ALTER TABLE comments DROP CONSTRAINT fk_comments_author');
        $this->addSql('ALTER TABLE comments ADD CONSTRAINT FK_COMMENTS_AUTHOR FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE');

        $this->addSql('ALTER TABLE news_posts DROP CONSTRAINT fk_news_posts_author');
        $this->addSql('ALTER TABLE news_posts ADD CONSTRAINT FK_NEWS_POSTS_AUTHOR FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE cards DROP CONSTRAINT fk_cards_creator');
        $this->addSql('ALTER TABLE cards ADD CONSTRAINT FK_CARDS_CREATOR FOREIGN KEY (creator_id) REFERENCES users (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE cards ALTER creator_id SET NOT NULL');

        $this->addSql('ALTER TABLE comments DROP CONSTRAINT fk_comments_author');
        $this->addSql('ALTER TABLE comments ADD CONSTRAINT FK_COMMENTS_AUTHOR FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE comments ALTER author_id SET NOT NULL');

        $this->addSql('ALTER TABLE news_posts DROP CONSTRAINT fk_news_posts_author');
        $this->addSql('ALTER TABLE news_posts ADD CONSTRAINT FK_NEWS_POSTS_AUTHOR FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE news_posts ALTER author_id SET NOT NULL');

        $this->addSql('ALTER TABLE board_attachments ALTER uploader_id SET NOT NULL');
    }
}
