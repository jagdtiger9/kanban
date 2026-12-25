<?php

declare(strict_types=1);

namespace App\Wiki\Application\Message\Query;

use Aljerom\SymfonyBoilerplate\CQRS\Query;
use App\Wiki\Domain\WikiSyntax;
use Symfony\Component\Validator\Constraints as Assert;

final class SuggestWikiTargetsQuery implements Query
{
    public function __construct(
        #[Assert\Length(max: 100)]
        public string $q = '',
        #[Assert\Length(max: WikiSyntax::SLUG_MAX_LENGTH)]
        #[Assert\Regex(pattern: WikiSyntax::SLUG_PATTERN)]
        public ?string $slug = null,
    ) {
    }
}
