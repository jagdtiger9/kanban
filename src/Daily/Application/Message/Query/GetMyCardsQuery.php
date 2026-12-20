<?php

declare(strict_types=1);

namespace App\Daily\Application\Message\Query;

use Aljerom\SymfonyBoilerplate\CQRS\Query;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The actor's cards across their boards, one slice at a time (see VIEWS).
 */
final class GetMyCardsQuery implements Query
{
    /** Active slices come grouped by due date; drafts and archived are flat lists. */
    public const array VIEWS = ['active', 'assigned', 'executor', 'assignee', 'created', 'drafts', 'archived'];

    public function __construct(
        #[Assert\Choice(choices: self::VIEWS)]
        public string $view = 'active',
        public string $actorId = '',
    ) {
    }
}
