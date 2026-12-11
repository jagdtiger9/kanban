<?php

declare(strict_types=1);

namespace App\Shared\Domain\ValueObject;

final class TimeZone
{
    private function __construct(private readonly string $name)
    {
    }

    public static function fromString(?string $value): self
    {
        if ($value === null || trim($value) === '') {
            return self::utc();
        }

        try {
            $dateTimeZone = new \DateTimeZone($value);
        } catch (\Exception) {
            throw new \InvalidArgumentException(sprintf('Invalid timezone: %s', $value));
        }

        return new self($dateTimeZone->getName());
    }

    public static function utc(): self
    {
        return new self('UTC');
    }

    public function name(): string
    {
        return $this->name;
    }

    public function dateTimeZone(): \DateTimeZone
    {
        return new \DateTimeZone($this->name);
    }

    public function convert(\DateTimeImmutable $instant): \DateTimeImmutable
    {
        return $instant->setTimezone($this->dateTimeZone());
    }

    /**
     * Builds the local wall time on a date. Adding minutes to local midnight keeps
     * the typed wall time across DST transitions; a time inside the skipped
     * spring-forward hour shifts forward like PHP's own date parsing.
     */
    public function at(string $date, string $time): \DateTimeImmutable
    {
        [$hour, $minute] = self::parseTime($time);

        $midnight = new \DateTimeImmutable(sprintf('%s 00:00:00', $date), $this->dateTimeZone());

        return $midnight->modify(sprintf('+%d minutes', $hour * 60 + $minute));
    }

    public function translateTime(string $time, self $target, ?string $referenceDate = null): string
    {
        $referenceDate ??= (new \DateTimeImmutable())->format('Y-m-d');

        return $this->at($referenceDate, $time)->setTimezone($target->dateTimeZone())->format('H:i');
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name;
    }

    /**
     * @return array{int, int}
     */
    private static function parseTime(string $time): array
    {
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $matches)) {
            throw new \InvalidArgumentException(sprintf('Time must be in HH:MM format, got: %s', $time));
        }

        return [(int) $matches[1], (int) $matches[2]];
    }
}
