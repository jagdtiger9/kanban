<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204113623 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add projects.info markdown field for workflow notes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE projects ADD info TEXT NOT NULL DEFAULT ''");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE projects DROP info');
    }
}
