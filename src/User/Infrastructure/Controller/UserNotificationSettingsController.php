<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Controller;

use Aljerom\SymfonyBoilerplate\CQRS\CommandBus;
use App\Shared\Infrastructure\Security\SecurityUser;
use App\User\Application\Dto\TelegramLink;
use App\User\Application\Message\Command\CreateTelegramLinkCommand;
use App\User\Application\Message\Command\UpdateNotificationSettingsCommand;
use App\User\Domain\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;

final class UserNotificationSettingsController extends AbstractController
{
    public function __construct(
        private CommandBus $commandBus,
    ) {
    }

    public function update(UpdateNotificationSettingsCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json($this->settingsPayload($this->commandBus->dispatch($command)));
    }

    public function createTelegramLink(CreateTelegramLinkCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        /** @var TelegramLink $link */
        $link = $this->commandBus->dispatch($command);

        return $this->json([
            'link' => $link->link,
            'expiresAt' => $link->expiresAt?->format(\DateTimeInterface::ATOM),
        ]);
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
     * @return array{timezone: ?string, dndMode: ?string, dndFrom: ?string, dndTo: ?string}
     */
    private function settingsPayload(User $user): array
    {
        return [
            'timezone' => $user->timezone(),
            'dndMode' => $user->dndMode()->value,
            'dndFrom' => $user->dndFrom(),
            'dndTo' => $user->dndTo(),
        ];
    }
}
