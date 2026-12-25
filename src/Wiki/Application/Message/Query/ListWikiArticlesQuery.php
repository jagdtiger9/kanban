<?php

declare(strict_types=1);

namespace App\Wiki\Application\Message\Query;

use Aljerom\SymfonyBoilerplate\CQRS\Query;
use Symfony\Component\Validator\Constraints as Assert;

final class ListWikiArticlesQuery implements Query
{
    public function __construct(
        #[Assert\Length(max: 100)]
        public string $q = '',
    ) {
    }
}
