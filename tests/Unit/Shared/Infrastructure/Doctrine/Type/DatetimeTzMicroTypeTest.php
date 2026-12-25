<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Doctrine\Type;

use App\Shared\Infrastructure\Doctrine\Type\DatetimeTzMicroType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidFormat;
use Doctrine\DBAL\Types\Exception\InvalidType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DatetimeTzMicroTypeTest extends TestCase
{
    private DatetimeTzMicroType $type;
    private AbstractPlatform $platform;

    protected function setUp(): void
    {
        $this->type = new DatetimeTzMicroType();
        $this->platform = $this->createStub(AbstractPlatform::class);
    }

    #[DataProvider('providePhpValues')]
    public function testConvertsPhpValueToUtcDatabaseString(string $input, string $expected): void
    {
        $result = $this->type->convertToDatabaseValue(new \DateTimeImmutable($input), $this->platform);

        self::assertSame($expected, $result);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function providePhpValues(): iterable
    {
        yield 'UTC stays UTC' => ['2026-12-25T12:00:00+00:00', '2026-12-25 12:00:00.000000+00:00'];
        yield 'positive offset converts to UTC' => ['2026-12-25T12:00:00+03:00', '2026-12-25 09:00:00.000000+00:00'];
        yield 'negative offset crosses date' => ['2026-12-25T22:00:00-05:00', '2026-12-26 03:00:00.000000+00:00'];
        yield 'microseconds preserved' => ['2026-12-25T12:00:00.123456+03:00', '2026-12-25 09:00:00.123456+00:00'];
    }

    #[DataProvider('provideDatabaseValues')]
    public function testConvertsDatabaseStringToUtcPhpValue(string $input, string $expected): void
    {
        $result = $this->type->convertToPHPValue($input, $this->platform);

        self::assertNotNull($result);
        self::assertSame('UTC', $result->getTimezone()->getName());
        self::assertSame($expected, $result->format('Y-m-d H:i:s.uP'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideDatabaseValues(): iterable
    {
        yield 'UTC stays UTC' => ['2026-12-25 12:00:00+00', '2026-12-25 12:00:00.000000+00:00'];
        yield 'PG session offset converts to UTC' => ['2026-12-25 12:00:00+03', '2026-12-25 09:00:00.000000+00:00'];
        yield 'negative offset crosses date' => ['2026-12-25 22:00:00-05', '2026-12-26 03:00:00.000000+00:00'];
        yield 'microseconds preserved' => ['2026-12-25 12:00:00.123456+03', '2026-12-25 09:00:00.123456+00:00'];
    }

    public function testNormalizesAlreadyHydratedObjectToUtc(): void
    {
        $result = $this->type->convertToPHPValue(new \DateTimeImmutable('2026-12-25T12:00:00+03:00'), $this->platform);

        self::assertNotNull($result);
        self::assertSame('UTC', $result->getTimezone()->getName());
        self::assertSame('2026-12-25 09:00:00.000000+00:00', $result->format('Y-m-d H:i:s.uP'));
    }

    public function testNullStaysNull(): void
    {
        self::assertNull($this->type->convertToDatabaseValue(null, $this->platform));
        self::assertNull($this->type->convertToPHPValue(null, $this->platform));
    }

    public function testRejectsNonDateTimeImmutableOnWrite(): void
    {
        $this->expectException(InvalidType::class);

        $this->type->convertToDatabaseValue('2026-12-25T12:00:00+00:00', $this->platform);
    }

    public function testRejectsInvalidStringOnRead(): void
    {
        $this->expectException(InvalidFormat::class);

        $this->type->convertToPHPValue('not-a-datetime', $this->platform);
    }
}
