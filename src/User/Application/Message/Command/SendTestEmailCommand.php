<?php

declare(strict_types=1);

namespace App\User\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;
use App\User\Domain\ValueObject\EmailTemplateKind;
use Symfony\Component\Validator\Constraints as Assert;

final class SendTestEmailCommand implements Command
{
    public function __construct(
        #[Assert\Choice(callback: [EmailTemplateKind::class, 'values'])]
        public string $kind,
        #[Assert\NotBlank]
        #[Assert\Email]
        public string $email,
        public string $actorId = '',
    ) {
    }
}
