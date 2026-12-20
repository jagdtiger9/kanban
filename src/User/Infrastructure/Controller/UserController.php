<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Controller;

use Aljerom\SymfonyBoilerplate\CQRS\CommandBus;
use Aljerom\SymfonyBoilerplate\CQRS\QueryBus;
use App\Shared\Infrastructure\Security\SecurityUser;
use App\User\Application\Message\Command\ConfirmUserAccountCommand;
use App\User\Application\Message\Command\CreateUserCommand;
use App\User\Application\Message\Command\DeleteUserCommand;
use App\User\Application\Message\Command\DemoteUserFromNewsMakerCommand;
use App\User\Application\Message\Command\PromoteUserToNewsMakerCommand;
use App\User\Application\Message\Command\PurgeUserCommand;
use App\User\Application\Message\Command\UpdateUserRoleCommand;
use App\User\Application\Message\Query\ListUsersQuery;
use App\User\Application\Message\Query\SearchUsersQuery;
use App\User\Domain\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class UserController extends AbstractController
{
    public function __construct(
        private QueryBus $queryBus,
        private CommandBus $commandBus,
    ) {
    }

    public function search(SearchUsersQuery $query): JsonResponse
    {
        return $this->json(
            array_map(
                fn(User $user): array => [
                    'id' => (string)$user->id(),
                    'email' => $user->email(),
                    'displayName' => $user->displayName(),
                    'avatarVersion' => $user->avatarVersion(),
                    'avatarColor' => $user->avatarColor(),
                ],
                $this->queryBus->query($query),
            )
        );
    }

    public function list(ListUsersQuery $query, Security $security): JsonResponse
    {
        $query->actorId = $this->actorId($security);

        return $this->json(
            array_map(
                fn(User $user): array => $this->adminUserPayload($user),
                $this->queryBus->query($query),
            )
        );
    }

    public function create(CreateUserCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json(
            $this->adminUserPayload($this->commandBus->dispatch($command)),
            Response::HTTP_CREATED,
        );
    }

    public function confirmUser(ConfirmUserAccountCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json($this->adminUserPayload($this->commandBus->dispatch($command)));
    }

    public function promoteNewsMaker(PromoteUserToNewsMakerCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json($this->adminUserPayload($this->commandBus->dispatch($command)));
    }

    public function demoteNewsMaker(DemoteUserFromNewsMakerCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json($this->adminUserPayload($this->commandBus->dispatch($command)));
    }

    public function delete(DeleteUserCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json($this->adminUserPayload($this->commandBus->dispatch($command)));
    }

    public function purge(PurgeUserCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function updateRole(UpdateUserRoleCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json($this->adminUserPayload($this->commandBus->dispatch($command)));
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
     * @return array{id: string, email: string, displayName: string, role: string, isNewsMaker: bool, confirmed: bool, createdAt: string, deletedAt: ?string, avatarVersion: ?string, avatarColor: ?string}
     */
    private function adminUserPayload(User $user): array
    {
        return [
            'id' => (string)$user->id(),
            'email' => $user->email(),
            'displayName' => $user->displayName(),
            'role' => $user->role()->value,
            'isNewsMaker' => $user->isNewsMaker(),
            'confirmed' => $user->isConfirmed(),
            'createdAt' => $user->createdAt()->format(\DateTimeInterface::ATOM),
            'deletedAt' => $user->deletedAt()?->format(\DateTimeInterface::ATOM),
            'avatarVersion' => $user->avatarVersion(),
            'avatarColor' => $user->avatarColor(),
        ];
    }
}
