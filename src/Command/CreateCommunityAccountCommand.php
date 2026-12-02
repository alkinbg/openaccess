<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Community\AccountProvisioner;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;

#[AsCommand(name: 'app:community:account:create', description: 'Provision a synthetic local community account')]
final class CreateCommunityAccountCommand extends Command
{
    public function __construct(private readonly AccountProvisioner $provisioner)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('handle', InputArgument::REQUIRED)
            ->addOption('moderator', null, InputOption::VALUE_NONE)
            ->addOption('password-stdin', null, InputOption::VALUE_NONE, 'Read one password line from standard input (local CI only)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption('password-stdin')) {
            $password = rtrim((string) fgets(STDIN, 256), "\r\n");
        } elseif ($input->isInteractive()) {
            $question = (new Question('Password (hidden): '))->setHidden(true)->setHiddenFallback(false);
            $password = (string) $this->getHelper('question')->ask($input, $output, $question);
        } else {
            $output->writeln('<error>Interactive hidden input or --password-stdin required.</error>');
            return Command::INVALID;
        }

        try {
            $id = $this->provisioner->create((string) $input->getArgument('handle'), $password, (bool) $input->getOption('moderator'));
        } catch (InvalidArgumentException $exception) {
            $output->writeln('<error>'.$exception->getMessage().'</error>');
            return Command::INVALID;
        } finally {
            unset($password);
        }

        $output->writeln('Synthetic local account created: '.$id);
        return Command::SUCCESS;
    }
}
