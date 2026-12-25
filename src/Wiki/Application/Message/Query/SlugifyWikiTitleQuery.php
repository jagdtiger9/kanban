<?php

declare(strict_types=1);

namespace App\Wiki\Application\Message\Query;

use Aljerom\SymfonyBoilerplate\CQRS\Query;
use App\Wiki\Domain\WikiSyntax;
use Symfony\Component\Validator\Constraints as Assert;

final class SlugifyWikiTitleQuery implements Query
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: WikiSyntax::TITLE_MAX_LENGTH)]
        #[Assert\Regex(pattern: '/^[^\r\n]+$/D')]
        public string $title = '',
    ) {
    }
}
