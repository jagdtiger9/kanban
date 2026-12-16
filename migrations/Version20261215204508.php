<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Trimmed from the auto-generated diff: the diff also wanted to drop every FK
 * constraint in the schema (pre-existing drift — see docs/plans/user-deletion.md).
 * See docs/plans/user-roles.md.
 */
final class Version20261215204508 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Replace users.is_global_admin boolean with a tiered role column';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE users ADD role VARCHAR(32) DEFAULT 'ROLE_USER' NOT NULL");
        $this->addSql("UPDATE users SET role = 'ROLE_GLOBAL_ADMIN' WHERE is_global_admin = true");
        $this->addSql('ALTER TABLE users DROP is_global_admin');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD is_global_admin BOOLEAN DEFAULT false NOT NULL');
        $this->addSql("UPDATE users SET is_global_admin = true WHERE role = 'ROLE_GLOBAL_ADMIN'");
        $this->addSql('ALTER TABLE users DROP role');
    }
}
