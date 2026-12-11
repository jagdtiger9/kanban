<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210235547 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add projects.timezone';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE projects ADD timezone VARCHAR(64) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE projects DROP timezone');
    }
}
