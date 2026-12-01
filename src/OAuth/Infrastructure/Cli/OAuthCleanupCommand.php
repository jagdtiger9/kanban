<?php

declare(strict_types=1);

namespace App\OAuth\Infrastructure\Cli;

use Aljerom\SymfonyBoilerplate\CQRS\CommandBus;
use App\OAuth\Application\Message\Command\CleanupOAuthCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'oauth:cleanup', description: 'Delete old authorization codes and revoked or expired OAuth connections (daily cron)')]
final class OAuthCleanupCommand extends Command
{
    public function __construct(private CommandBus $commandBus)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var array{codes: int, tokens: int} $deleted */
        $deleted = $this->commandBus->dispatch(new CleanupOAuthCommand());
        $output->writeln(sprintf('Deleted %d authorization codes and %d connections.', $deleted['codes'], $deleted['tokens']));

        return Command::SUCCESS;
    }
}
