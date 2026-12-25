<?php

declare(strict_types=1);

namespace App\Wiki\Infrastructure\Cli;

use Aljerom\SymfonyBoilerplate\CQRS\CommandBus;
use App\Wiki\Application\Message\Command\ReindexWikiCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:wiki:reindex', description: 'Rebuild the wiki index from Markdown files on disk')]
final class ReindexWikiCliCommand extends Command
{
    public function __construct(private CommandBus $commandBus)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var array{created: int, updated: int, unchanged: int, removed: int} $counts */
        $counts = $this->commandBus->dispatch(new ReindexWikiCommand());

        $io = new SymfonyStyle($input, $output);
        $io->success(
            sprintf(
                'Wiki reindexed: %d created, %d updated, %d unchanged, %d removed.',
                $counts['created'],
                $counts['updated'],
                $counts['unchanged'],
                $counts['removed'],
            )
        );

        return Command::SUCCESS;
    }
}
