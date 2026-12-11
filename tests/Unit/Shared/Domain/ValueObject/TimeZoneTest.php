<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\ValueObject;

use App\Shared\Domain\ValueObject\TimeZone;
use PHPUnit\Framework\TestCase;

final class TimeZoneTest extends TestCase
{
    public function testFromStringNullIsUtc(): void
    {
        self::assertTrue(TimeZone::fromString(null)->equals(TimeZone::utc()));
        self::assertSame('UTC', TimeZone::fromString(null)->name());
    }

    public function testFromStringBlankIsUtc(): void
    {
        self::assertSame('UTC', TimeZone::fromString('  ')->name());
    }

    public function testUtcIsUtc(): void
    {
        self::assertSame('UTC', TimeZone::utc()->name());
        self::assertSame('UTC', TimeZone::utc()->dateTimeZone()->getName());
    }

    public function testFromStringValidatesIanaName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TimeZone::fromString('Not/AZone');
    }

    public function testFromStringKeepsValidNameAsAccepted(): void
    {
        self::assertSame('Europe/Moscow', TimeZone::fromString('Europe/Moscow')->name());
        self::assertSame('UTC', TimeZone::fromString('utc')->name());
    }

    public function testConvertMovesInstantToLocalTime(): void
    {
        $instant = new \DateTimeImmutable('2026-01-15 12:00:00', new \DateTimeZone('UTC'));

        $paris = TimeZone::fromString('Europe/Paris')->convert($instant);

        self::assertSame('13:00', $paris->format('H:i'));
        self::assertSame($instant->getTimestamp(), $paris->getTimestamp());
    }

    public function testAtBuildsLocalWallTime(): void
    {
        $start = TimeZone::fromString('Europe/Paris')->at('2026-01-15', '18:30');

        self::assertSame('2026-01-15 18:30:00', $start->format('Y-m-d H:i:s'));
        self::assertSame('17:30', $start->setTimezone(new \DateTimeZone('UTC'))->format('H:i'));
    }

    public function testAtPreservesWallTimeAcrossSpringForward(): void
    {
        $paris = TimeZone::fromString('Europe/Paris');

        self::assertSame('09:00', $paris->at('2026-03-29', '09:00')->format('H:i'));
    }

    public function testAtShiftsTimeInsideSpringForwardGapForward(): void
    {
        $paris = TimeZone::fromString('Europe/Paris');

        self::assertSame('03:30', $paris->at('2026-03-29', '02:30')->format('H:i'));
    }

    public function testAtRejectsInvalidTime(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TimeZone::utc()->at('2026-01-15', '24:00');
    }

    public function testAtRejectsMalformedTime(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TimeZone::utc()->at('2026-01-15', '9:00');
    }

    public function testTranslateTimeProjectToUtc(): void
    {
        $paris = TimeZone::fromString('Europe/Paris');

        self::assertSame('17:00', $paris->translateTime('18:00', TimeZone::utc(), '2026-01-15'));
    }

    public function testTranslateTimeUtcToProject(): void
    {
        $paris = TimeZone::fromString('Europe/Paris');

        self::assertSame('19:00', TimeZone::utc()->translateTime('18:00', $paris, '2026-01-15'));
    }

    public function testTranslateTimeDependsOnReferenceDateDst(): void
    {
        $paris = TimeZone::fromString('Europe/Paris');

        self::assertSame('17:00', $paris->translateTime('18:00', TimeZone::utc(), '2026-01-15'));
        self::assertSame('16:00', $paris->translateTime('18:00', TimeZone::utc(), '2026-07-15'));
    }

    public function testTranslateTimeDefaultsReferenceDateToToday(): void
    {
        $today = (new \DateTimeImmutable())->format('Y-m-d');

        $expected = TimeZone::fromString('Europe/Paris')->at($today, '00:00')
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format('H:i');

        self::assertSame(
            $expected,
            TimeZone::fromString('Europe/Paris')->translateTime('00:00', TimeZone::utc()),
        );
    }

    public function testEqualsComparesNames(): void
    {
        self::assertTrue(TimeZone::fromString('Europe/Paris')->equals(TimeZone::fromString('Europe/Paris')));
        self::assertFalse(TimeZone::fromString('Europe/Paris')->equals(TimeZone::utc()));
    }
}
