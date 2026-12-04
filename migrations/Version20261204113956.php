<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204113956 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add is_draft flag to cards';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE cards ADD is_draft BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE cards DROP is_draft');
    }
}
