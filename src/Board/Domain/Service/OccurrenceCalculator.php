<?php

declare(strict_types=1);

namespace App\Board\Domain\Service;

use App\Board\Domain\Enum\OccurrenceState;
use App\Board\Domain\Enum\RecurrenceKind;
use App\Board\Domain\ValueObject\RecurrenceRule;

final class OccurrenceCalculator
{
    public function currentPeriod(RecurrenceRule $rule, \DateTimeImmutable $now, ?string $projectTimezone): string
    {
        $boundaryTz = $rule->anchorTimeZone($projectTimezone);

        $local = $boundaryTz->convert($now);
        $period = $this->periodFor($rule, $local);

        if ($boundaryTz->at($period, $rule->time()) > $now) {
            $period = $this->periodFor($rule, $local->modify('-1 day'));
        }

        return $period;
    }

    /** @param list<string> $completedPeriods */
    public function state(RecurrenceRule $rule, array $completedPeriods, \DateTimeImmutable $now, ?string $projectTimezone): OccurrenceState
    {
        return in_array($this->currentPeriod($rule, $now, $projectTimezone), $completedPeriods, true)
            ? OccurrenceState::Completed
            : OccurrenceState::Pending;
    }

    private function periodFor(RecurrenceRule $rule, \DateTimeImmutable $local): string
    {
        return match ($rule->kind()) {
            RecurrenceKind::Weekly => $this->weeklyPeriod($rule, $local),
            RecurrenceKind::Monthly => $this->monthlyPeriod($rule, $local),
        };
    }

    private function weeklyPeriod(RecurrenceRule $rule, \DateTimeImmutable $local): string
    {
        $todayWeekday = (int)$local->format('N');
        $offset = 7;
        foreach ($rule->weekdays() as $weekday) {
            $offset = min($offset, ($todayWeekday - $weekday + 7) % 7);
        }

        return $local->modify(sprintf('-%d days', $offset))->format('Y-m-d');
    }

    private function monthlyPeriod(RecurrenceRule $rule, \DateTimeImmutable $local): string
    {
        $dayOfMonth = (int)$local->format('j');
        $daysInMonth = (int)$local->format('t');
        $latest = null;
        foreach ($rule->monthDays() as $monthDay) {
            $effective = min($monthDay, $daysInMonth);
            if ($effective <= $dayOfMonth && ($latest === null || $effective > $latest)) {
                $latest = $effective;
            }
        }
        if ($latest !== null) {
            return $local->setDate((int)$local->format('Y'), (int)$local->format('n'), $latest)->format('Y-m-d');
        }

        $previousMonth = $local->modify('first day of last month');
        $daysInPreviousMonth = (int)$previousMonth->format('t');
        $latest = 0;
        foreach ($rule->monthDays() as $monthDay) {
            $latest = max($latest, min($monthDay, $daysInPreviousMonth));
        }

        return $previousMonth
            ->setDate((int)$previousMonth->format('Y'), (int)$previousMonth->format('n'), $latest)
            ->format('Y-m-d');
    }
}
