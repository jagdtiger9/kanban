<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230075221 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Board chat: messages, read marks, board and site chat settings';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE chat_board_settings (project_id UUID NOT NULL, retention_days INT NOT NULL, PRIMARY KEY (project_id))');
        $this->addSql('CREATE TABLE chat_messages (id UUID NOT NULL, project_id UUID NOT NULL, author_id UUID DEFAULT NULL, body TEXT NOT NULL, reply_to_id UUID DEFAULT NULL, file_name VARCHAR(255) DEFAULT NULL, file_storage_key VARCHAR(255) DEFAULT NULL, file_mime_type VARCHAR(127) DEFAULT NULL, file_size_bytes BIGINT DEFAULT NULL, created_at TIMESTAMP(6) WITH TIME ZONE NOT NULL, edited_at TIMESTAMP(6) WITH TIME ZONE, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_EF20C9A633AC6BC7 ON chat_messages (file_storage_key)');
        $this->addSql('CREATE INDEX idx_chat_messages_project_created ON chat_messages (project_id, created_at, id)');
        $this->addSql('CREATE TABLE chat_read_marks (id UUID NOT NULL, project_id UUID NOT NULL, user_id UUID NOT NULL, last_read_at TIMESTAMP(6) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_chat_read_marks_project_user ON chat_read_marks (project_id, user_id)');
        $this->addSql('CREATE TABLE chat_settings (id SMALLINT NOT NULL, max_retention_days INT NOT NULL, max_file_megabytes INT NOT NULL, PRIMARY KEY (id))');

        // Indexes on the user columns keep user deletion from scanning the chat tables.
        $this->addSql('CREATE INDEX idx_chat_messages_author ON chat_messages (author_id)');
        $this->addSql('CREATE INDEX idx_chat_read_marks_user ON chat_read_marks (user_id)');
        $this->addSql('ALTER TABLE chat_messages ADD CONSTRAINT fk_chat_messages_project FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE chat_messages ADD CONSTRAINT fk_chat_messages_author FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE chat_read_marks ADD CONSTRAINT fk_chat_read_marks_project FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE chat_read_marks ADD CONSTRAINT fk_chat_read_marks_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE chat_board_settings ADD CONSTRAINT fk_chat_board_settings_project FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE chat_board_settings');
        $this->addSql('DROP TABLE chat_messages');
        $this->addSql('DROP TABLE chat_read_marks');
        $this->addSql('DROP TABLE chat_settings');
    }
}
