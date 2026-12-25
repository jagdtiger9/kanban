<?php

declare(strict_types=1);

namespace App\Wiki\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;
use App\Wiki\Domain\WikiSyntax;
use Symfony\Component\Validator\Constraints as Assert;

final class SaveWikiArticleCommand implements Command
{
    public function __construct(
        #[Assert\Length(max: WikiSyntax::SLUG_MAX_LENGTH)]
        #[Assert\Regex(pattern: WikiSyntax::SLUG_PATTERN)]
        public string $slug,
        #[Assert\NotBlank]
        #[Assert\Length(max: WikiSyntax::TITLE_MAX_LENGTH)]
        #[Assert\Regex(pattern: '/^[^\r\n]+$/D')]
        public string $title,
        public string $content = '',
        #[Assert\Length(max: 32)]
        public string $expectedHash = '',
        public string $actorId = '',
    ) {
    }
}
