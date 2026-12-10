<?php

declare(strict_types=1);

namespace App\User\Application\Validation;

use Attribute;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;

#[Attribute(Attribute::TARGET_CLASS)]
final class DndWindow extends Constraint
{
    #[HasNamedArguments]
    public function __construct(
        public string $message = 'A DND window needs two different times',
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(groups: $groups, payload: $payload);
    }

    public function getTargets(): string|array
    {
        return self::CLASS_CONSTRAINT;
    }

    public function validatedBy(): string
    {
        return DndWindowValidator::class;
    }
}
