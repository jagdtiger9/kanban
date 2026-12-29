<?php

declare(strict_types=1);

namespace App\User\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;
use App\User\Domain\ValueObject\EmailTemplateKind;
use Symfony\Component\Validator\Constraints as Assert;

final class UpdateEmailTemplateCommand implements Command
{
    public function __construct(
        #[Assert\Choice(callback: [EmailTemplateKind::class, 'values'])]
        public string $kind,
        #[Assert\NotBlank]
        #[Assert\Length(max: 200)]
        public string $subject,
        #[Assert\NotBlank]
        #[Assert\Length(max: 20000)]
        public string $markdown,
        #[Assert\NotBlank]
        #[Assert\Length(max: 60000)]
        public string $html,
        public string $actorId = '',
    ) {
    }
}
