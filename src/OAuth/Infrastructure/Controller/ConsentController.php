<?php

declare(strict_types=1);

namespace App\OAuth\Infrastructure\Controller;

use Aljerom\SymfonyBoilerplate\CQRS\CommandBus;
use Aljerom\SymfonyBoilerplate\CQRS\QueryBus;
use App\OAuth\Application\Message\Command\DecideAuthorizationCommand;
use App\OAuth\Application\Message\Command\RevokeConnectionCommand;
use App\OAuth\Application\Message\Query\GetAuthorizationRequestQuery;
use App\OAuth\Application\Message\Query\ListConnectionsQuery;
use App\Shared\Infrastructure\Security\SecurityUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/** The signed-in user's side: the consent screen (steps 5, 6) and connected applications. */
final class ConsentController extends AbstractController
{
    public function __construct(
        private CommandBus $commandBus,
        private QueryBus $queryBus,
    ) {
    }

    public function show(GetAuthorizationRequestQuery $query, Security $security): JsonResponse
    {
        $query->actorId = $this->actorId($security);

        return $this->json($this->queryBus->query($query));
    }

    public function decide(DecideAuthorizationCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json(['redirectTo' => $this->commandBus->dispatch($command)]);
    }

    public function connections(ListConnectionsQuery $query, Security $security): JsonResponse
    {
        $query->actorId = $this->actorId($security);

        return $this->json($this->queryBus->query($query));
    }

    public function revoke(RevokeConnectionCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function actorId(Security $security): string
    {
        $user = $security->getUser();
        if (!$user instanceof SecurityUser) {
            throw new \LogicException('Unexpected user type');
        }

        return (string)$user->getId();
    }
}
