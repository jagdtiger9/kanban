<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209223713 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add notification settings columns to users';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD timezone VARCHAR(64) DEFAULT NULL');
        $this->addSql("ALTER TABLE users ADD dnd_mode VARCHAR(16) DEFAULT 'off' NOT NULL");
        $this->addSql('ALTER TABLE users ADD dnd_from VARCHAR(5) DEFAULT NULL');
        $this->addSql('ALTER TABLE users ADD dnd_to VARCHAR(5) DEFAULT NULL');
        $this->addSql('ALTER TABLE users ADD telegram_link_token_hash VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE users ADD telegram_link_token_expires_at TIMESTAMP(6) WITH TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP telegram_link_token_expires_at');
        $this->addSql('ALTER TABLE users DROP telegram_link_token_hash');
        $this->addSql('ALTER TABLE users DROP dnd_to');
        $this->addSql('ALTER TABLE users DROP dnd_from');
        $this->addSql('ALTER TABLE users DROP dnd_mode');
        $this->addSql('ALTER TABLE users DROP timezone');
    }
}
