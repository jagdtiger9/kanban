<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Cli;

use Aljerom\SymfonyBoilerplate\CQRS\CommandBus;
use App\Shared\Domain\Exception\AccessForbiddenException;
use App\User\Application\Message\Command\PurgeUserCommand;
use App\User\Domain\Repository\UserRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:user:purge', description: 'Permanently delete a soft-deleted user and anonymize their content')]
final class PurgeUserCliCommand extends Command
{
    public function __construct(
        private CommandBus $commandBus,
        private UserRepository $userRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'Email of the user to purge');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $user = $this->userRepository->findByEmail(strtolower(trim((string)$input->getArgument('email'))));
        if ($user === null) {
            $io->error('User not found');

            return self::FAILURE;
        }

        try {
            $this->commandBus->dispatch(new PurgeUserCommand((string)$user->id(), null));
        } catch (AccessForbiddenException $e) {
            $io->error($e->getMessage());

            return self::FAILURE;
        }

        $io->success(sprintf('Purged %s (%s)', $user->email(), $user->id()));

        return self::SUCCESS;
    }
}
