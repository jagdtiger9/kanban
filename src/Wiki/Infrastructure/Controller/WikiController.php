<?php

declare(strict_types=1);

namespace App\Wiki\Infrastructure\Controller;

use Aljerom\SymfonyBoilerplate\CQRS\CommandBus;
use Aljerom\SymfonyBoilerplate\CQRS\QueryBus;
use App\Shared\Infrastructure\Security\SecurityUser;
use App\Wiki\Application\Message\Command\SaveWikiArticleCommand;
use App\Wiki\Application\Message\Query\GetWikiArticleQuery;
use App\Wiki\Application\Message\Query\ListWikiArticlesQuery;
use App\Wiki\Application\Message\Query\SlugifyWikiTitleQuery;
use App\Wiki\Application\Message\Query\SuggestWikiTargetsQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class WikiController extends AbstractController
{
    public function __construct(
        private CommandBus $commandBus,
        private QueryBus $queryBus,
    ) {
    }

    public function list(ListWikiArticlesQuery $query): JsonResponse
    {
        return new JsonResponse($this->queryBus->query($query));
    }

    public function get(GetWikiArticleQuery $query): JsonResponse
    {
        /** @var array<string, mixed> $article */
        $article = $this->queryBus->query($query);

        return new JsonResponse($this->articlePayload($article));
    }

    public function save(SaveWikiArticleCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        /** @var array{created: bool, article: array<string, mixed>} $result */
        $result = $this->commandBus->dispatch($command);

        return new JsonResponse(
            $this->articlePayload($result['article']),
            $result['created'] ? Response::HTTP_CREATED : Response::HTTP_OK,
        );
    }

    public function slugify(SlugifyWikiTitleQuery $query): JsonResponse
    {
        return new JsonResponse($this->queryBus->query($query));
    }

    public function suggest(SuggestWikiTargetsQuery $query): JsonResponse
    {
        return new JsonResponse($this->queryBus->query($query));
    }

    private function actorId(Security $security): string
    {
        $user = $security->getUser();
        if (!$user instanceof SecurityUser) {
            throw new \LogicException('Unexpected user type');
        }

        return (string)$user->getId();
    }

    /**
     * @param array<string, mixed> $article
     *
     * @return array<string, mixed>
     */
    private function articlePayload(array $article): array
    {
        /** @var array<string, bool> $resolvedTargets */
        $resolvedTargets = $article['resolvedTargets'];

        $article['resolvedTargets'] = (object)$resolvedTargets;

        return $article;
    }
}
