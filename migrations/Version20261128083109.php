<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261128083109 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'MCP: knb_ tokens in the mcp_tokens table instead of files under var/mcp-tokens';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE mcp_tokens (user_id UUID NOT NULL, secret_hash VARCHAR(64) NOT NULL, expires_at TIMESTAMP(6) WITH TIME ZONE NOT NULL, created_at TIMESTAMP(6) WITH TIME ZONE NOT NULL, PRIMARY KEY (user_id))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE mcp_tokens');
    }
}
