<?php

declare(strict_types=1);

namespace App\Board\Infrastructure\Adapter;

use App\Board\Domain\Port\ProjectTimezoneProvider;
use App\Board\Domain\Repository\BoardRepository;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\ColumnRepository;
use App\Project\Domain\Repository\ProjectRepository;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(ProjectTimezoneProvider::class)]
final class ProjectTimezoneProviderAdapter implements ProjectTimezoneProvider
{
    public function __construct(
        private CardRepository $cards,
        private ColumnRepository $columns,
        private BoardRepository $boards,
        private ProjectRepository $projects,
    ) {
    }

    public function timezoneForCard(UuidInterface $cardId): ?string
    {
        $card = $this->cards->findById($cardId);
        if ($card === null) {
            return null;
        }

        $column = $this->columns->findById($card->columnId());
        if ($column === null) {
            return null;
        }

        $projectId = $this->boards->findById($column->boardId())?->projectId();

        return $projectId === null ? null : $this->projects->findById($projectId)?->timezone();
    }
}
