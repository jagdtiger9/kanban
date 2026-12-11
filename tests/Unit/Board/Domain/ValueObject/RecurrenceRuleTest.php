<?php

declare(strict_types=1);

namespace App\Tests\Unit\Board\Domain\ValueObject;

use App\Board\Domain\Enum\RecurrenceKind;
use App\Board\Domain\Enum\RecurrenceTimeMode;
use App\Board\Domain\ValueObject\RecurrenceRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RecurrenceRuleTest extends TestCase
{
    public function testWeeklyNormalizesWeekdays(): void
    {
        $rule = RecurrenceRule::weekly([5, 1, 3, 3]);

        self::assertSame(RecurrenceKind::Weekly, $rule->kind());
        self::assertSame([1, 3, 5], $rule->weekdays());
    }

    public function testWeeklyAcceptsEveryWeekday(): void
    {
        $rule = RecurrenceRule::weekly([7, 1, 2, 3, 4, 5, 6]);

        self::assertSame([1, 2, 3, 4, 5, 6, 7], $rule->weekdays());
    }

    public function testWeeklyRejectsEmptyWeekdays(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecurrenceRule::weekly([]);
    }

    public function testWeeklyRejectsOutOfRangeWeekday(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecurrenceRule::weekly([0, 8]);
    }

    public function testWeeklyRejectsNonIntegerWeekday(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecurrenceRule::weekly(['2026-12-25']);
    }

    public function testMonthlyNormalizesMonthDays(): void
    {
        $rule = RecurrenceRule::monthly([31, 1, 15, 1]);

        self::assertSame(RecurrenceKind::Monthly, $rule->kind());
        self::assertSame([1, 15, 31], $rule->monthDays());
    }

    public function testMonthlyRejectsEmptyMonthDays(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecurrenceRule::monthly([]);
    }

    public function testMonthlyRejectsOutOfRangeMonthDay(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecurrenceRule::monthly([32]);
    }

    public function testFromArrayRoundTripsEveryKind(): void
    {
        $rules = [
            RecurrenceRule::weekly([1, 2, 3, 4, 5, 6, 7]),
            RecurrenceRule::weekly([1, 3, 5]),
            RecurrenceRule::monthly([1, 15, 31]),
        ];

        foreach ($rules as $rule) {
            self::assertTrue($rule->equals(RecurrenceRule::fromArray($rule->toArray())));
        }
    }

    public function testToArrayAlwaysHasTheSameShape(): void
    {
        self::assertSame(
            ['kind' => 'weekly', 'weekdays' => [1], 'monthDays' => [], 'time' => '00:00', 'timeMode' => 'project'],
            RecurrenceRule::weekly([1])->toArray(),
        );
    }

    public function testTimeDefaultsToMidnightInProjectMode(): void
    {
        $rule = RecurrenceRule::weekly([1]);

        self::assertSame('00:00', $rule->time());
        self::assertSame(RecurrenceTimeMode::Project, $rule->timeMode());
    }

    public function testCustomTimeAndModeAreStored(): void
    {
        $rule = RecurrenceRule::weekly([1], '18:30', RecurrenceTimeMode::User);

        self::assertSame('18:30', $rule->time());
        self::assertSame(RecurrenceTimeMode::User, $rule->timeMode());
        self::assertSame('18:30', $rule->toArray()['time']);
        self::assertSame('user', $rule->toArray()['timeMode']);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidTimes(): iterable
    {
        yield 'hour 24' => ['24:00'];
        yield 'single digit hour' => ['9:00'];
        yield 'letters' => ['aa:bb'];
        yield 'minute 60' => ['12:60'];
        yield 'plain word' => ['noon'];
    }

    #[DataProvider('invalidTimes')]
    public function testWeeklyRejectsInvalidTime(string $time): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecurrenceRule::weekly([1], $time);
    }

    public function testMonthlyRejectsInvalidTime(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecurrenceRule::monthly([1], '25:99');
    }

    public function testFromArrayDefaultsMissingTimeAndMode(): void
    {
        $rule = RecurrenceRule::fromArray(['kind' => 'weekly', 'weekdays' => [2]]);

        self::assertSame('00:00', $rule->time());
        self::assertSame(RecurrenceTimeMode::Project, $rule->timeMode());
    }

    public function testFromArrayRejectsUnknownTimeMode(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecurrenceRule::fromArray(['kind' => 'weekly', 'weekdays' => [2], 'timeMode' => 'server']);
    }

    public function testFromArrayRejectsNonStringTime(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecurrenceRule::fromArray(['kind' => 'weekly', 'weekdays' => [2], 'time' => 9]);
    }

    public function testFromArrayRejectsInvalidTime(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecurrenceRule::fromArray(['kind' => 'weekly', 'weekdays' => [2], 'time' => '24:00']);
    }

    public function testFromArrayRoundTripsTimeAndMode(): void
    {
        $rule = RecurrenceRule::fromArray([
            'kind' => 'monthly',
            'monthDays' => [15],
            'time' => '07:45',
            'timeMode' => 'user',
        ]);

        self::assertTrue($rule->equals(RecurrenceRule::monthly([15], '07:45', RecurrenceTimeMode::User)));
    }

    public function testFromArrayRejectsUnknownKind(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecurrenceRule::fromArray(['kind' => 'hourly']);
    }

    public function testFromArrayRejectsRemovedDailyKind(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecurrenceRule::fromArray(['kind' => 'daily']);
    }

    public function testFromArrayRejectsMissingWeekdays(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecurrenceRule::fromArray(['kind' => 'weekly']);
    }

    public function testFromArrayRejectsRemovedOnceKind(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecurrenceRule::fromArray(['kind' => 'once', 'targetDate' => '2026-12-31']);
    }

    public function testFromArrayRejectsNonArrayList(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecurrenceRule::fromArray(['kind' => 'weekly', 'weekdays' => 5]);
    }

    public function testEqualsComparesKindAndFields(): void
    {
        self::assertTrue(RecurrenceRule::weekly([1, 3])->equals(RecurrenceRule::weekly([3, 1, 1])));
        self::assertFalse(RecurrenceRule::weekly([1, 3])->equals(RecurrenceRule::weekly([1, 4])));
        self::assertFalse(RecurrenceRule::weekly([1])->equals(RecurrenceRule::monthly([1])));
        self::assertFalse(RecurrenceRule::monthly([1])->equals(RecurrenceRule::monthly([2])));
        self::assertFalse(RecurrenceRule::weekly([1], '09:00')->equals(RecurrenceRule::weekly([1], '10:00')));
        self::assertFalse(
            RecurrenceRule::weekly([1], '09:00', RecurrenceTimeMode::User)
                ->equals(RecurrenceRule::weekly([1], '09:00', RecurrenceTimeMode::Project)),
        );
    }

    public function testProjectModeAnchorsToProjectTimezone(): void
    {
        $rule = RecurrenceRule::weekly([1], '18:00', RecurrenceTimeMode::Project);

        self::assertSame('Europe/Paris', $rule->anchorTimeZone('Europe/Paris')->name());
        self::assertSame('UTC', $rule->anchorTimeZone(null)->name());
    }

    public function testUserModeAnchorsToUtc(): void
    {
        $rule = RecurrenceRule::weekly([1], '18:00', RecurrenceTimeMode::User);

        self::assertSame('UTC', $rule->anchorTimeZone('Europe/Paris')->name());
    }
}
