<?php

declare(strict_types=1);

namespace App\Board\Application\Message\Command;

use Symfony\Component\Validator\Constraints as Assert;

final class RecurrenceRulePayload
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Choice(choices: ['weekly', 'monthly'])]
        public string $kind = '',
        /** @var list<int> */
        #[Assert\All([new Assert\Type('integer'), new Assert\Range(min: 1, max: 7)])]
        public array $weekdays = [],
        /** @var list<int> */
        #[Assert\All([new Assert\Type('integer'), new Assert\Range(min: 1, max: 31)])]
        public array $monthDays = [],
        #[Assert\Regex(pattern: '/^([01]\d|2[0-3]):[0-5]\d$/')]
        public ?string $time = null,
        #[Assert\Choice(choices: ['project', 'user'])]
        public ?string $timeMode = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind,
            'weekdays' => $this->weekdays,
            'monthDays' => $this->monthDays,
            'time' => $this->time ?? '00:00',
            'timeMode' => $this->timeMode ?? 'project',
        ];
    }
}
