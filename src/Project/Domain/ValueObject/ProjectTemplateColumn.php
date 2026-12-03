<?php

declare(strict_types=1);

namespace App\Project\Domain\ValueObject;

use App\Board\Domain\Enum\ColumnKind;

final readonly class ProjectTemplateColumn
{
    public function __construct(
        public string $name,
        public ColumnKind $kind,
    ) {
    }
}
