<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Cli;

use Aljerom\SymfonyBoilerplate\CQRS\CommandBus;
use App\User\Application\Message\Command\PurgeUnconfirmedUsersCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:user:purge-unconfirmed',
    description: 'Delete accounts that were not confirmed within the time set in Registration settings (run by cron)',
)]
final class PurgeUnconfirmedUsersCliCommand extends Command
{
    public function __construct(
        private CommandBus $commandBus,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var int $removed */
        $removed = $this->commandBus->dispatch(new PurgeUnconfirmedUsersCommand());

        (new SymfonyStyle($input, $output))->success(sprintf('Removed %d unconfirmed account(s)', $removed));

        return self::SUCCESS;
    }
}
