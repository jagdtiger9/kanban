<?php

declare(strict_types=1);

namespace App\Board\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;
use Symfony\Component\Validator\Constraints as Assert;

final class ReorderChecklistItemCommand implements Command
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $cardId,
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $itemId,
        #[Assert\NotNull]
        #[Assert\GreaterThanOrEqual(0)]
        public int $position = 0,
        public string $actorId = '',
    ) {
    }
}
