<?php

declare(strict_types=1);

namespace App\User\Application\MessageHandler;

use App\User\Application\Dto\TelegramLink;
use App\User\Application\Message\Command\CreateTelegramLinkCommand;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\Repository\UserRepository;
use Ramsey\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class CreateTelegramLinkCommandHandler
{
    public function __construct(
        private UserRepository $userRepository,
        #[Autowire('%telegram_bot_username%')]
        private string $telegramBotUsername,
    ) {
    }

    public function __invoke(CreateTelegramLinkCommand $command): TelegramLink
    {
        $actorId = Uuid::fromString($command->actorId);
        $user = $this->userRepository->findById($actorId);
        if ($user === null) {
            throw new UserNotFoundException('User not found');
        }

        if ($this->telegramBotUsername === '') {
            return TelegramLink::notConfigured();
        }

        $token = bin2hex(random_bytes(32));
        $expiresAt = new \DateTimeImmutable('+24 hours');
        $user->beginTelegramLinkToken(hash('sha256', $token), $expiresAt);
        $this->userRepository->save($user);

        return new TelegramLink(
            'https://t.me/' . $this->telegramBotUsername . '?start=' . $token,
            $expiresAt,
        );
    }
}
