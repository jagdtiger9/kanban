<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201142727 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'OAuth: refresh token family, to detect a replay of any older refresh token';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE oauth_tokens ADD refresh_family_hash VARCHAR(64) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_oauth_tokens_refresh_family ON oauth_tokens (refresh_family_hash)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_oauth_tokens_refresh_family');
        $this->addSql('ALTER TABLE oauth_tokens DROP refresh_family_hash');
    }
}
