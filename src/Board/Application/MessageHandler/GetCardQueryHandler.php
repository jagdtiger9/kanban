<?php

declare(strict_types=1);

namespace App\Board\Application\MessageHandler;

use App\Board\Application\Message\Query\GetCardQuery;
use App\Board\Application\Service\CardGuard;
use App\Board\Domain\Entity\Attachment;
use App\Board\Domain\Entity\Card;
use App\Board\Domain\Entity\CardActivity;
use App\Board\Domain\Entity\Comment;
use App\Board\Domain\Port\ProjectTimezoneProvider;
use App\Board\Domain\Repository\AttachmentRepository;
use App\Board\Domain\Repository\CardActivityRepository;
use App\Board\Domain\Repository\CardOccurrenceRepository;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\CommentRepository;
use App\Board\Domain\Service\OccurrenceCalculator;
use App\Shared\Domain\ValueObject\TimeZone;
use App\User\Domain\Repository\UserRepository;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class GetCardQueryHandler
{
    public function __construct(
        private CardGuard $guard,
        private CardRepository $cardRepository,
        private CommentRepository $commentRepository,
        private AttachmentRepository $attachmentRepository,
        private CardActivityRepository $activityRepository,
        private CardOccurrenceRepository $occurrenceRepository,
        private OccurrenceCalculator $calculator,
        private ProjectTimezoneProvider $projectTimezones,
        private UserRepository $userRepository,
    ) {
    }

    /**
     * @return array{
     *     card: Card,
     *     linkedCard: ?Card,
     *     comments: list<Comment>,
     *     attachments: list<Attachment>,
     *     activities: list<CardActivity>,
     *     timeline: list<Comment|CardActivity>,
     *     occurrence: array{state: string, period: string, time: string, timezone: string}|null,
     * }
     */
    public function __invoke(GetCardQuery $query): array
    {
        $actorId = Uuid::fromString($query->actorId);
        $card = $this->guard->requireCard(Uuid::fromString($query->cardId), $actorId);
        $comments = $this->commentRepository->findByCard($card->id());
        $activities = $this->activityRepository->findByCard($card->id());

        return [
            'card' => $card,
            'linkedCard' => $card->linkedCardId() === null ? null : $this->cardRepository->findById($card->linkedCardId()),
            'comments' => $comments,
            'attachments' => $this->attachmentRepository->findByCard($card->id()),
            'activities' => $activities,
            'timeline' => $this->timeline($comments, $activities),
            'occurrence' => $this->occurrence($card, $actorId),
        ];
    }

    /** @return array{state: string, period: string, time: string, timezone: string}|null */
    private function occurrence(Card $card, UuidInterface $actorId): ?array
    {
        $rule = $card->recurrence();
        if ($rule === null) {
            return null;
        }
        $today = new \DateTimeImmutable();
        $projectTimezone = $this->projectTimezones->timezoneForCard($card->id());
        $period = $this->calculator->currentPeriod($rule, $today, $projectTimezone);
        $completed = $this->occurrenceRepository->findCompletedPeriodsByCards([$card->id()])[(string) $card->id()] ?? [];
        $viewerTimezone = TimeZone::fromString($this->userRepository->findById($actorId)?->timezone());

        return [
            'state' => $this->calculator->state($rule, $completed, $today, $projectTimezone)->value,
            'period' => $period,
            'time' => $rule->anchorTimeZone($projectTimezone)
                ->translateTime($rule->time(), $viewerTimezone, $today->format('Y-m-d')),
            'timezone' => $viewerTimezone->name(),
        ];
    }

    /**
     * Comment events duplicate the comment itself, which is already a feed entry.
     *
     * @param list<Comment> $comments
     * @param list<CardActivity> $activities
     *
     * @return list<Comment|CardActivity>
     */
    private function timeline(array $comments, array $activities): array
    {
        $entries = $comments;
        foreach ($activities as $activity) {
            if (!in_array($activity->type(), ['comment_added', 'comment_edited'], true)) {
                $entries[] = $activity;
            }
        }

        usort(
            $entries,
            static fn(Comment|CardActivity $a, Comment|CardActivity $b): int => ($b->createdAt() <=> $a->createdAt())
                ?: strcmp($b->id()->toString(), $a->id()->toString()),
        );

        return $entries;
    }
}
