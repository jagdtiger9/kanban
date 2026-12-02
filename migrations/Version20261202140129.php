<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202140129 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add column_daily_settings for per-user daily task column flags';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE column_daily_settings (id UUID NOT NULL, user_id UUID NOT NULL, column_id UUID NOT NULL, mode VARCHAR(20) NOT NULL, created_at TIMESTAMP(6) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_column_daily_settings_user_column ON column_daily_settings (user_id, column_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE column_daily_settings');
    }
}
