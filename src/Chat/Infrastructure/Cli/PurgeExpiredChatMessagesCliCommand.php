<?php

declare(strict_types=1);

namespace App\Chat\Infrastructure\Cli;

use Aljerom\SymfonyBoilerplate\CQRS\CommandBus;
use App\Chat\Application\Message\Command\PurgeExpiredChatMessagesCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:chat:purge-expired',
    description: 'Delete chat messages older than the retention of their board, with their files (run by cron)',
)]
final class PurgeExpiredChatMessagesCliCommand extends Command
{
    public function __construct(
        private CommandBus $commandBus,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var int $removed */
        $removed = $this->commandBus->dispatch(new PurgeExpiredChatMessagesCommand());

        (new SymfonyStyle($input, $output))->success(sprintf('Removed %d chat message(s)', $removed));

        return self::SUCCESS;
    }
}
