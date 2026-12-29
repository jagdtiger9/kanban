<?php

declare(strict_types=1);

namespace App\User\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;
use App\User\Domain\ValueObject\EmailTemplateKind;
use Symfony\Component\Validator\Constraints as Assert;

final class ResetEmailTemplateCommand implements Command
{
    public function __construct(
        #[Assert\Choice(callback: [EmailTemplateKind::class, 'values'])]
        public string $kind,
        public string $actorId = '',
    ) {
    }
}
