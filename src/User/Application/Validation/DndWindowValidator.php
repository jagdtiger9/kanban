<?php

declare(strict_types=1);

namespace App\User\Application\Validation;

use App\User\Application\Message\Command\UpdateNotificationSettingsCommand;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class DndWindowValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof DndWindow) {
            throw new UnexpectedTypeException($constraint, DndWindow::class);
        }

        if (!$value instanceof UpdateNotificationSettingsCommand) {
            throw new UnexpectedValueException($value, UpdateNotificationSettingsCommand::class);
        }

        if ($value->dndMode !== 'window') {
            return;
        }

        if ($value->dndFrom !== null && $value->dndTo !== null && $value->dndFrom !== $value->dndTo) {
            return;
        }

        $this->context->buildViolation($constraint->message)->addViolation();
    }
}
