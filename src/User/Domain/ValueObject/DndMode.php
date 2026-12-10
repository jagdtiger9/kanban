<?php

declare(strict_types=1);

namespace App\User\Domain\ValueObject;

enum DndMode: string
{
    case Off = 'off';
    case Window = 'window';
    case AlwaysOn = 'always_on';
}
