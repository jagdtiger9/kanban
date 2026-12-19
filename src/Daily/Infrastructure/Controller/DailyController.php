<?php

declare(strict_types=1);

namespace App\Daily\Infrastructure\Controller;

use Aljerom\SymfonyBoilerplate\CQRS\QueryBus;
use App\Daily\Application\Dto\DailyCardEntry;
use App\Daily\Application\Dto\DailyPage;
use App\Daily\Application\Message\Query\GetDailyQuery;
use App\Shared\Infrastructure\Security\SecurityUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;

final class DailyController extends AbstractController
{
    public function __construct(
        private QueryBus $queryBus,
    ) {
    }

    public function get(GetDailyQuery $query, Security $security): JsonResponse
    {
        $user = $security->getUser();
        if (!$user instanceof SecurityUser) {
            throw new \LogicException('Unexpected user type');
        }
        $query->actorId = (string)$user->getId();

        /** @var DailyPage $page */
        $page = $this->queryBus->query($query);

        return $this->json([
            'date' => $page->date,
            'events' => $page->events,
            'tasks' => array_map($this->entryPayload(...), $page->tasks),
            'recurrentTasks' => array_map($this->entryPayload(...), $page->recurrentTasks),
            'stickers' => array_map($this->entryPayload(...), $page->stickers),
        ]);
    }

    /**
     * @return array{
     *     projectId: string,
     *     projectName: string,
     *     columnId: string,
     *     columnName: string,
     *     cardId: string,
     *     cardTitle: string,
     *     dueDate: ?string,
     *     executorId: ?string,
     *     assigneeIds: list<string>,
     *     occurrencePeriod: ?string,
     *     occurrenceState: ?string,
     *     occurrenceTime: ?string,
     * }
     */
    private function entryPayload(DailyCardEntry $entry): array
    {
        return [
            'projectId' => $entry->projectId,
            'projectName' => $entry->projectName,
            'columnId' => $entry->columnId,
            'columnName' => $entry->columnName,
            'cardId' => $entry->cardId,
            'cardTitle' => $entry->cardTitle,
            'dueDate' => $entry->dueDate,
            'executorId' => $entry->executorId,
            'assigneeIds' => $entry->assigneeIds,
            'occurrencePeriod' => $entry->occurrencePeriod,
            'occurrenceState' => $entry->occurrenceState,
            'occurrenceTime' => $entry->occurrenceTime,
        ];
    }
}
