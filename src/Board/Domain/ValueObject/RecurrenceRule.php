<?php

declare(strict_types=1);

namespace App\Board\Domain\ValueObject;

use App\Board\Domain\Enum\RecurrenceKind;
use App\Board\Domain\Enum\RecurrenceTimeMode;
use App\Shared\Domain\ValueObject\TimeZone;

final class RecurrenceRule
{
    /**
     * @param list<int> $weekdays
     * @param list<int> $monthDays
     */
    private function __construct(
        private readonly RecurrenceKind $kind,
        private readonly array $weekdays,
        private readonly array $monthDays,
        private readonly string $time,
        private readonly RecurrenceTimeMode $timeMode,
    ) {
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            throw new \InvalidArgumentException('Recurrence time must be in HH:MM format');
        }
    }

    /**
     * @param array<mixed> $weekdays
     */
    public static function weekly(array $weekdays, string $time = '00:00', RecurrenceTimeMode $timeMode = RecurrenceTimeMode::Project): self
    {
        return new self(RecurrenceKind::Weekly, self::normalizeInts($weekdays, 1, 7, 'weekday'), [], $time, $timeMode);
    }

    /**
     * @param array<mixed> $monthDays
     */
    public static function monthly(array $monthDays, string $time = '00:00', RecurrenceTimeMode $timeMode = RecurrenceTimeMode::Project): self
    {
        return new self(RecurrenceKind::Monthly, [], self::normalizeInts($monthDays, 1, 31, 'month day'), $time, $timeMode);
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $kind = $data['kind'] ?? null;
        if (!is_string($kind) || RecurrenceKind::tryFrom($kind) === null) {
            throw new \InvalidArgumentException('Recurrence kind must be one of: weekly, monthly');
        }

        $time = $data['time'] ?? '00:00';
        if (!is_string($time)) {
            throw new \InvalidArgumentException('Recurrence time must be a string');
        }

        $timeMode = $data['timeMode'] ?? RecurrenceTimeMode::Project->value;
        if (!is_string($timeMode) || RecurrenceTimeMode::tryFrom($timeMode) === null) {
            throw new \InvalidArgumentException('Recurrence time mode must be one of: project, user');
        }

        return match (RecurrenceKind::from($kind)) {
            RecurrenceKind::Weekly => self::weekly(
                self::requireList($data['weekdays'] ?? [], 'weekdays'),
                $time,
                RecurrenceTimeMode::from($timeMode),
            ),
            RecurrenceKind::Monthly => self::monthly(
                self::requireList($data['monthDays'] ?? [], 'month days'),
                $time,
                RecurrenceTimeMode::from($timeMode),
            ),
        };
    }

    /**
     * @return array{kind: string, weekdays: list<int>, monthDays: list<int>, time: string, timeMode: string}
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'weekdays' => $this->weekdays,
            'monthDays' => $this->monthDays,
            'time' => $this->time,
            'timeMode' => $this->timeMode->value,
        ];
    }

    public function equals(self $other): bool
    {
        return $this->toArray() === $other->toArray();
    }

    public function kind(): RecurrenceKind
    {
        return $this->kind;
    }

    /** @return list<int> */
    public function weekdays(): array
    {
        return $this->weekdays;
    }

    /** @return list<int> */
    public function monthDays(): array
    {
        return $this->monthDays;
    }

    public function time(): string
    {
        return $this->time;
    }

    public function timeMode(): RecurrenceTimeMode
    {
        return $this->timeMode;
    }

    /**
     * The TZ the typed time means in: project TZ for project mode; UTC for user
     * mode, whose stored time was already converted from the setter's TZ.
     */
    public function anchorTimeZone(?string $projectTimezone): TimeZone
    {
        return $this->timeMode === RecurrenceTimeMode::Project
            ? TimeZone::fromString($projectTimezone)
            : TimeZone::utc();
    }

    /**
     * @param array<mixed> $values
     *
     * @return list<int>
     */
    private static function normalizeInts(array $values, int $min, int $max, string $label): array
    {
        if ($values === []) {
            throw new \InvalidArgumentException(sprintf('Recurrence requires at least one %s', $label));
        }

        $unique = [];
        foreach ($values as $value) {
            if (!is_int($value) || $value < $min || $value > $max) {
                throw new \InvalidArgumentException(
                    sprintf(
                        'Every %s must be an integer between %d and %d',
                        $label,
                        $min,
                        $max,
                    )
                );
            }
            $unique[$value] = true;
        }

        $result = array_keys($unique);
        sort($result);

        return $result;
    }

    /** @return array<mixed> */
    private static function requireList(mixed $value, string $label): array
    {
        if (!is_array($value)) {
            throw new \InvalidArgumentException(sprintf('The %s list must be an array', $label));
        }

        return $value;
    }
}
