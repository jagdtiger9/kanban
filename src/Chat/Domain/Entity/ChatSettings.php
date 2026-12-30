<?php

declare(strict_types=1);

namespace App\Chat\Domain\Entity;

use App\Chat\Domain\Exception\InvalidChatSettingsException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Site-wide chat settings, one row; an empty table means the defaults.
 */
#[ORM\Entity]
#[ORM\Table(name: 'chat_settings')]
class ChatSettings
{
    public const int ID = 1;
    public const int DEFAULT_MAX_RETENTION_DAYS = 60;
    public const int DEFAULT_MAX_FILE_MEGABYTES = 100;
    public const int MAX_RETENTION_DAYS_LIMIT = 3650;
    // the upload limit of the site (MediaPolicy::MAX_MEDIA_BYTES); the setting can only lower it
    public const int MAX_FILE_MEGABYTES_LIMIT = 100;

    #[ORM\Id]
    #[ORM\Column(type: Types::SMALLINT)]
    private int $id;

    #[ORM\Column(type: Types::INTEGER)]
    private int $maxRetentionDays;

    #[ORM\Column(type: Types::INTEGER)]
    private int $maxFileMegabytes;

    private function __construct()
    {
        $this->id = self::ID;
        $this->maxRetentionDays = self::DEFAULT_MAX_RETENTION_DAYS;
        $this->maxFileMegabytes = self::DEFAULT_MAX_FILE_MEGABYTES;
    }

    public static function createDefault(): self
    {
        return new self();
    }

    public function id(): int
    {
        return $this->id;
    }

    public function maxRetentionDays(): int
    {
        return $this->maxRetentionDays;
    }

    public function maxFileMegabytes(): int
    {
        return $this->maxFileMegabytes;
    }

    public function maxFileBytes(): int
    {
        return $this->maxFileMegabytes * 1024 * 1024;
    }

    public function update(int $maxRetentionDays, int $maxFileMegabytes): void
    {
        if ($maxRetentionDays < 1 || $maxRetentionDays > self::MAX_RETENTION_DAYS_LIMIT) {
            throw new InvalidChatSettingsException(sprintf(
                'The maximum retention must be between 1 and %d days',
                self::MAX_RETENTION_DAYS_LIMIT,
            ));
        }
        if ($maxFileMegabytes < 1 || $maxFileMegabytes > self::MAX_FILE_MEGABYTES_LIMIT) {
            throw new InvalidChatSettingsException(sprintf(
                'The file size limit must be between 1 and %d MB',
                self::MAX_FILE_MEGABYTES_LIMIT,
            ));
        }

        $this->maxRetentionDays = $maxRetentionDays;
        $this->maxFileMegabytes = $maxFileMegabytes;
    }

    /**
     * A board without its own setting keeps messages for the maximum; a board setting
     * above a lowered maximum is cut to it.
     */
    public function effectiveRetentionDays(?ChatBoardSettings $board): int
    {
        if ($board === null) {
            return $this->maxRetentionDays;
        }

        return min($board->retentionDays(), $this->maxRetentionDays);
    }
}
