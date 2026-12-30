<?php

declare(strict_types=1);

namespace App\Chat\Domain\Entity;

use App\Chat\Domain\Exception\InvalidChatSettingsException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * Chat settings of one board, set by its admin. No row means the site-wide maximum.
 */
#[ORM\Entity]
#[ORM\Table(name: 'chat_board_settings')]
class ChatBoardSettings
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $projectId;

    #[ORM\Column(type: Types::INTEGER)]
    private int $retentionDays;

    private function __construct(UuidInterface $projectId, int $retentionDays)
    {
        $this->projectId = $projectId;
        $this->retentionDays = $retentionDays;
    }

    public static function create(UuidInterface $projectId, int $retentionDays, int $maxRetentionDays): self
    {
        $settings = new self($projectId, $maxRetentionDays);
        $settings->changeRetention($retentionDays, $maxRetentionDays);

        return $settings;
    }

    public function projectId(): UuidInterface
    {
        return $this->projectId;
    }

    public function retentionDays(): int
    {
        return $this->retentionDays;
    }

    public function changeRetention(int $retentionDays, int $maxRetentionDays): void
    {
        if ($retentionDays < 1 || $retentionDays > $maxRetentionDays) {
            throw new InvalidChatSettingsException(sprintf(
                'The retention must be between 1 and %d days',
                $maxRetentionDays,
            ));
        }

        $this->retentionDays = $retentionDays;
    }
}
