<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261128180449 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'OAuth: oauth_clients, oauth_authorization_codes, oauth_tokens';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE oauth_clients (id UUID NOT NULL, name VARCHAR(255) NOT NULL, redirect_uris JSON NOT NULL, created_at TIMESTAMP(6) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE TABLE oauth_authorization_codes (code_hash VARCHAR(64) NOT NULL, client_id UUID NOT NULL, user_id UUID NOT NULL, redirect_uri TEXT NOT NULL, code_challenge VARCHAR(128) NOT NULL, resource TEXT NOT NULL, expires_at TIMESTAMP(6) WITH TIME ZONE NOT NULL, used_at TIMESTAMP(6) WITH TIME ZONE DEFAULT NULL, token_id UUID DEFAULT NULL, created_at TIMESTAMP(6) WITH TIME ZONE NOT NULL, PRIMARY KEY (code_hash))');
        $this->addSql('CREATE TABLE oauth_tokens (id UUID NOT NULL, access_token_hash VARCHAR(64) NOT NULL, access_expires_at TIMESTAMP(6) WITH TIME ZONE NOT NULL, refresh_token_hash VARCHAR(64) NOT NULL, refresh_expires_at TIMESTAMP(6) WITH TIME ZONE NOT NULL, client_id UUID NOT NULL, user_id UUID NOT NULL, resource TEXT NOT NULL, created_at TIMESTAMP(6) WITH TIME ZONE NOT NULL, last_used_at TIMESTAMP(6) WITH TIME ZONE DEFAULT NULL, revoked_at TIMESTAMP(6) WITH TIME ZONE DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_oauth_tokens_user ON oauth_tokens (user_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_oauth_tokens_access ON oauth_tokens (access_token_hash)');
        $this->addSql('CREATE UNIQUE INDEX uniq_oauth_tokens_refresh ON oauth_tokens (refresh_token_hash)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE oauth_tokens');
        $this->addSql('DROP TABLE oauth_authorization_codes');
        $this->addSql('DROP TABLE oauth_clients');
    }
}
