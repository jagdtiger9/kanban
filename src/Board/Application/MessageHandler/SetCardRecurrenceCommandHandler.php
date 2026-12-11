<?php

declare(strict_types=1);

namespace App\Board\Application\MessageHandler;

use App\Board\Application\Message\Command\RecurrenceRulePayload;
use App\Board\Application\Message\Command\SetCardRecurrenceCommand;
use App\Board\Application\Service\CardGuard;
use App\Board\Domain\Exception\InvalidRecurrenceException;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\ValueObject\RecurrenceRule;
use App\Shared\Domain\ValueObject\TimeZone;
use App\User\Domain\Repository\UserRepository;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class SetCardRecurrenceCommandHandler
{
    public function __construct(
        private CardGuard $guard,
        private CardRepository $cardRepository,
        private UserRepository $userRepository,
    ) {
    }

    public function __invoke(SetCardRecurrenceCommand $command): void
    {
        $actorId = Uuid::fromString($command->actorId);

        $card = $this->guard->requireCard(Uuid::fromString($command->cardId), $actorId);
        $this->guard->requireTaskCard($card);

        try {
            $rule = $command->recurrence === null
                ? null
                : RecurrenceRule::fromArray($this->ruleData($command->recurrence, $actorId));
        } catch (\InvalidArgumentException $e) {
            throw new InvalidRecurrenceException($e->getMessage(), 0, $e);
        }

        $card->changeRecurrence($rule, $actorId);
        $this->cardRepository->save($card);
    }

    /**
     * User mode has no stable TZ anchor on the card, so the typed time is
     * converted to UTC here — the setter sees it fire at their typed time,
     * everyone else sees their local equivalent.
     *
     * @return array<string, mixed>
     */
    private function ruleData(RecurrenceRulePayload $payload, UuidInterface $actorId): array
    {
        $data = $payload->toArray();
        if ($payload->timeMode !== 'user') {
            return $data;
        }

        $actorTimezone = $this->userRepository->findById($actorId)?->timezone();
        $data['time'] = TimeZone::fromString($actorTimezone)->translateTime($data['time'], TimeZone::utc());

        return $data;
    }
}
