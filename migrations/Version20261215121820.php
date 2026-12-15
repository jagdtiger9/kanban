<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Trimmed from the auto-generated diff: the diff also wanted to drop every FK
 * constraint in the schema (pre-existing drift — entities map user references
 * as scalar columns while migrations hand-added FKs). See docs/plans/user-deletion.md.
 */
final class Version20261215121820 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add nullable deleted_at to users (soft delete)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD deleted_at TIMESTAMP(6) WITH TIME ZONE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP deleted_at');
    }
}
