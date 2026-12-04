<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Cli;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

#[AsCommand(name: 'app:mail:test', description: 'Send test mail')]
final class TestMail extends Command
{
    public function __construct(
        private MailerInterface $mailer,
        private string $mailerFrom,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            // the command help shown when running the command with the "--help" option
            ->setHelp('Recipient email')
            ->addArgument(
                'email',
                InputArgument::REQUIRED,
                'Recipient email'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = trim((string)$input->getArgument('email'));

        try {
            $email = new Email()
                ->from($this->mailerFrom)
                ->to($email)
                ->subject('Hi from Flowkeeper!')
                ->text('Test message.')
                ->html('<p>HTML-версия <strong>письма</strong>.</p>');

            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            dump($e->getMessage(), $e->getDebug());
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
