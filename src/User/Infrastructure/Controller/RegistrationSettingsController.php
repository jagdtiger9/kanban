<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Controller;

use Aljerom\SymfonyBoilerplate\CQRS\CommandBus;
use Aljerom\SymfonyBoilerplate\CQRS\QueryBus;
use App\Shared\Infrastructure\Security\SecurityUser;
use App\User\Application\Message\Command\ResetEmailTemplateCommand;
use App\User\Application\Message\Command\SendTestEmailCommand;
use App\User\Application\Message\Command\UpdateEmailTemplateCommand;
use App\User\Application\Message\Command\UpdateRegistrationSettingsCommand;
use App\User\Application\Message\Query\GetRegistrationSettingsQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;

final class RegistrationSettingsController extends AbstractController
{
    public function __construct(
        private QueryBus $queryBus,
        private CommandBus $commandBus,
    ) {
    }

    public function show(GetRegistrationSettingsQuery $query, Security $security): JsonResponse
    {
        $query->actorId = $this->actorId($security);

        return $this->json($this->queryBus->query($query));
    }

    public function update(UpdateRegistrationSettingsCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return $this->settings($security);
    }

    public function updateTemplate(UpdateEmailTemplateCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return $this->settings($security);
    }

    public function resetTemplate(ResetEmailTemplateCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return $this->settings($security);
    }

    public function sendTest(SendTestEmailCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return $this->json(['message' => sprintf('A test letter was sent to %s.', $command->email)]);
    }

    private function settings(Security $security): JsonResponse
    {
        return $this->json($this->queryBus->query(new GetRegistrationSettingsQuery($this->actorId($security))));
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
