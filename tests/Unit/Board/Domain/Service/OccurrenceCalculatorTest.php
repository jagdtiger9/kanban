<?php

declare(strict_types=1);

namespace App\Tests\Unit\Board\Domain\Service;

use App\Board\Domain\Enum\OccurrenceState;
use App\Board\Domain\Enum\RecurrenceTimeMode;
use App\Board\Domain\Service\OccurrenceCalculator;
use App\Board\Domain\ValueObject\RecurrenceRule;
use PHPUnit\Framework\TestCase;

final class OccurrenceCalculatorTest extends TestCase
{
    private OccurrenceCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new OccurrenceCalculator();
    }

    private static function utc(string $dateTime): \DateTimeImmutable
    {
        return new \DateTimeImmutable($dateTime, new \DateTimeZone('UTC'));
    }

    public function testEveryDayCurrentPeriodIsToday(): void
    {
        self::assertSame(
            '2026-11-26',
            $this->calculator->currentPeriod(
                RecurrenceRule::weekly([1, 2, 3, 4, 5, 6, 7]),
                self::utc('2026-11-26 15:30'),
                null,
            ),
        );
    }

    public function testEveryDayIsCompletedWhenTodayIsCompleted(): void
    {
        self::assertSame(
            OccurrenceState::Completed,
            $this->calculator->state(
                RecurrenceRule::weekly([1, 2, 3, 4, 5, 6, 7]),
                ['2026-11-26'],
                self::utc('2026-11-26 00:00'),
                null,
            ),
        );
    }

    public function testEveryDayIsPendingOtherwise(): void
    {
        $rule = RecurrenceRule::weekly([1, 2, 3, 4, 5, 6, 7]);

        self::assertSame(
            OccurrenceState::Pending,
            $this->calculator->state($rule, [], self::utc('2026-11-26 00:00'), null),
        );
        self::assertSame(
            OccurrenceState::Pending,
            $this->calculator->state($rule, ['2026-11-25'], self::utc('2026-11-26 00:00'), null),
        );
    }

    public function testWeeklyCurrentPeriodIsMostRecentMatchingWeekday(): void
    {
        // 2026-11-26 is a Thursday
        self::assertSame(
            '2026-11-23',
            $this->calculator->currentPeriod(RecurrenceRule::weekly([1]), self::utc('2026-11-26 00:00'), null),
        );
        self::assertSame(
            '2026-11-20',
            $this->calculator->currentPeriod(RecurrenceRule::weekly([5]), self::utc('2026-11-26 00:00'), null),
        );
    }

    public function testWeeklyIncludesTodayWhenTodayMatches(): void
    {
        self::assertSame(
            '2026-11-26',
            $this->calculator->currentPeriod(RecurrenceRule::weekly([1, 4]), self::utc('2026-11-26 00:00'), null),
        );
    }

    public function testWeeklyIsPendingWhenTheCurrentPeriodIsUncompleted(): void
    {
        self::assertSame(
            OccurrenceState::Pending,
            $this->calculator->state(RecurrenceRule::weekly([4]), [], self::utc('2026-11-26 00:00'), null),
        );
        // The period fell on Monday and today is Thursday — still pending, not overdue.
        self::assertSame(
            OccurrenceState::Pending,
            $this->calculator->state(RecurrenceRule::weekly([1]), [], self::utc('2026-11-26 00:00'), null),
        );
    }

    public function testWeeklyIsCompletedWhenCurrentPeriodIsCompleted(): void
    {
        self::assertSame(
            OccurrenceState::Completed,
            $this->calculator->state(
                RecurrenceRule::weekly([1]),
                ['2026-11-23'],
                self::utc('2026-11-26 00:00'),
                null,
            ),
        );
    }

    public function testWeeklyResetsAfterTheNextOccurrenceArrives(): void
    {
        self::assertSame(
            OccurrenceState::Pending,
            $this->calculator->state(
                RecurrenceRule::weekly([4]),
                ['2026-11-19'],
                self::utc('2026-11-26 00:00'),
                null,
            ),
        );
    }

    public function testMonthlyCurrentPeriodPicksLatestMatchingDayNotAfterToday(): void
    {
        self::assertSame(
            '2026-11-15',
            $this->calculator->currentPeriod(RecurrenceRule::monthly([1, 15, 20]), self::utc('2026-11-18 00:00'), null),
        );
    }

    public function testMonthlyIncludesTodayWhenTodayMatches(): void
    {
        self::assertSame(
            '2026-11-26',
            $this->calculator->currentPeriod(RecurrenceRule::monthly([26]), self::utc('2026-11-26 00:00'), null),
        );
    }

    public function testMonthlyIsPendingWhenCurrentPeriodIsUncompleted(): void
    {
        self::assertSame(
            OccurrenceState::Pending,
            $this->calculator->state(RecurrenceRule::monthly([25]), [], self::utc('2026-11-26 00:00'), null),
        );
    }

    public function testMonthlyIsCompletedWhenCurrentPeriodIsCompleted(): void
    {
        self::assertSame(
            OccurrenceState::Completed,
            $this->calculator->state(
                RecurrenceRule::monthly([25]),
                ['2026-11-25'],
                self::utc('2026-11-26 00:00'),
                null,
            ),
        );
    }

    public function testMonthlyClampsDay31ToTheLastDayOfTheMonth(): void
    {
        self::assertSame(
            '2026-04-30',
            $this->calculator->currentPeriod(RecurrenceRule::monthly([31]), self::utc('2026-04-30 00:00'), null),
        );
        self::assertSame(
            '2028-02-29',
            $this->calculator->currentPeriod(RecurrenceRule::monthly([31]), self::utc('2028-02-29 00:00'), null),
        );
        self::assertSame(
            '2026-01-31',
            $this->calculator->currentPeriod(RecurrenceRule::monthly([31]), self::utc('2026-02-15 00:00'), null),
        );
    }

    public function testDefaultMidnightProjectUtcKeepsLegacyBehavior(): void
    {
        self::assertSame(
            '2026-11-26',
            $this->calculator->currentPeriod(
                RecurrenceRule::weekly([1, 2, 3, 4, 5, 6, 7]),
                self::utc('2026-11-26 23:59:59'),
                null,
            ),
        );
        self::assertSame(
            '2026-11-23',
            $this->calculator->currentPeriod(RecurrenceRule::weekly([1]), self::utc('2026-11-26 00:00:01'), null),
        );
    }

    public function testBeforeRuleTimeTheCurrentPeriodIsThePreviousOccurrence(): void
    {
        // 2026-12-07 is a Monday
        $rule = RecurrenceRule::weekly([1], '18:00');

        self::assertSame(
            '2026-11-30',
            $this->calculator->currentPeriod($rule, self::utc('2026-12-07 09:00'), null),
        );
        self::assertSame(
            '2026-12-07',
            $this->calculator->currentPeriod($rule, self::utc('2026-12-07 19:00'), null),
        );
    }

    public function testProjectModeAnchorsToProjectTimezone(): void
    {
        // 2026-12-08 is a Tuesday; 17:30 UTC is 18:30 in Paris
        $rule = RecurrenceRule::weekly([2], '18:00');

        self::assertSame(
            '2026-12-08',
            $this->calculator->currentPeriod($rule, self::utc('2026-12-08 17:30'), 'Europe/Paris'),
        );
        // 16:30 UTC is still 17:30 in Paris — before 18:00 Paris, the previous Tuesday
        self::assertSame(
            '2026-12-01',
            $this->calculator->currentPeriod($rule, self::utc('2026-12-08 16:30'), 'Europe/Paris'),
        );
    }

    public function testProjectModeComputesPeriodFromProjectLocalDate(): void
    {
        // 23:30 UTC on Tuesday is already 00:30 Wednesday in Paris
        $rule = RecurrenceRule::weekly([3], '18:00');

        self::assertSame(
            '2026-12-02',
            $this->calculator->currentPeriod($rule, self::utc('2026-12-08 23:30'), 'Europe/Paris'),
        );
    }

    public function testUserModeIgnoresProjectTimezoneAndAnchorsToUtc(): void
    {
        // 2026-12-07 is a Monday; the stored UTC time must flip the boundary
        $rule = RecurrenceRule::weekly([1], '18:00', RecurrenceTimeMode::User);

        self::assertSame(
            '2026-11-30',
            $this->calculator->currentPeriod($rule, self::utc('2026-12-07 17:00'), 'Europe/Paris'),
        );
        self::assertSame(
            '2026-12-07',
            $this->calculator->currentPeriod($rule, self::utc('2026-12-07 18:00'), 'Europe/Paris'),
        );
    }

    public function testProjectModeHandlesSpringForwardGap(): void
    {
        // 2026-03-29 is a Sunday; Paris springs forward 02:00 -> 03:00 (01:00 UTC)
        $rule = RecurrenceRule::weekly([7], '02:30');

        self::assertSame(
            '2026-03-29',
            $this->calculator->currentPeriod($rule, self::utc('2026-03-29 01:30'), 'Europe/Paris'),
        );
        self::assertSame(
            '2026-03-22',
            $this->calculator->currentPeriod($rule, self::utc('2026-03-29 01:29'), 'Europe/Paris'),
        );
    }

    public function testMonthlyStepsBackToOneDayBeforeTheRuleTime(): void
    {
        $rule = RecurrenceRule::monthly([1], '18:00');

        self::assertSame(
            '2026-12-01',
            $this->calculator->currentPeriod($rule, self::utc('2026-12-01 19:00'), null),
        );
        self::assertSame(
            '2026-11-01',
            $this->calculator->currentPeriod($rule, self::utc('2026-12-01 10:00'), null),
        );
    }

    public function testMonthlyInProjectTimezoneFlipsOnProjectTime(): void
    {
        // New York is UTC-5 in December
        $rule = RecurrenceRule::monthly([15], '01:00');

        self::assertSame(
            '2026-12-15',
            $this->calculator->currentPeriod($rule, self::utc('2026-12-15 06:30'), 'America/New_York'),
        );
        self::assertSame(
            '2026-11-15',
            $this->calculator->currentPeriod($rule, self::utc('2026-12-15 05:30'), 'America/New_York'),
        );
    }

    public function testStateUsesTheBoundaryTimezone(): void
    {
        // 2026-12-07 is a Monday
        $rule = RecurrenceRule::weekly([1], '18:00');

        self::assertSame(
            OccurrenceState::Completed,
            $this->calculator->state($rule, ['2026-12-07'], self::utc('2026-12-07 19:00'), null),
        );
        self::assertSame(
            OccurrenceState::Pending,
            $this->calculator->state($rule, ['2026-12-07'], self::utc('2026-12-07 09:00'), null),
        );
    }
}
