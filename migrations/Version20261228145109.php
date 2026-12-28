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
final class Version20261228145109 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add registration_settings table and password reset token to users';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE registration_settings (id SMALLINT NOT NULL, requests_per_hour INT NOT NULL, link_ttl_hours INT NOT NULL, unconfirmed_ttl_hours INT NOT NULL, email_templates JSONB DEFAULT \'{}\' NOT NULL, PRIMARY KEY (id))');
        $this->addSql('ALTER TABLE users ADD password_reset_token_hash VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE users ADD password_reset_token_expires_at TIMESTAMP(6) WITH TIME ZONE');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_1483A5E9FBE5498 ON users (password_reset_token_hash)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_1483A5E9FBE5498');
        $this->addSql('ALTER TABLE users DROP password_reset_token_hash');
        $this->addSql('ALTER TABLE users DROP password_reset_token_expires_at');
        $this->addSql('DROP TABLE registration_settings');
    }
}
