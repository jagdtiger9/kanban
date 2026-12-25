<?php

declare(strict_types=1);

namespace App\Wiki\Application\MessageHandler;

use App\Wiki\Application\Message\Query\SlugifyWikiTitleQuery;
use App\Wiki\Application\Service\WikiSlugger;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SlugifyWikiTitleQueryHandler
{
    public function __construct(private WikiSlugger $slugger)
    {
    }

    /**
     * @return array{slug: string}
     */
    public function __invoke(SlugifyWikiTitleQuery $query): array
    {
        return ['slug' => $this->slugger->slugForTitle($query->title)];
    }
}
