<?php

declare(strict_types=1);

namespace App\Wiki\Application\Service;

use App\Wiki\Domain\Repository\WikiArticleRepository;
use App\Wiki\Domain\WikiSyntax;
use Symfony\Component\String\Slugger\AsciiSlugger;

final readonly class WikiSlugger
{
    private AsciiSlugger $slugger;

    public function __construct(private WikiArticleRepository $articleRepository)
    {
        $this->slugger = new AsciiSlugger();
    }

    public function slugForTitle(string $title): string
    {
        $base = $this->slugger->slug($title, '-')->lower()->toString();
        $base = trim(substr($base, 0, WikiSyntax::SLUG_MAX_LENGTH), '-');
        if ($base === '') {
            $base = 'article';
        }
        if (!$this->articleRepository->existsBySlug($base)) {
            return $base;
        }

        for ($suffix = 2; ; $suffix++) {
            $suffixText = '-' . $suffix;
            $candidate =
                rtrim(
                    substr($base, 0, WikiSyntax::SLUG_MAX_LENGTH - strlen($suffixText)),
                    '-',
                ) . $suffixText;
            if (!$this->articleRepository->existsBySlug($candidate)) {
                return $candidate;
            }
        }
    }
}
