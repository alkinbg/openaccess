<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Mapping\GeographicAuditService;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:geo:audit', description: 'Audit a stored geographic snapshot without modifying it')]
final class AuditGeographyCommand extends Command
{
    public function __construct(private readonly GeographicAuditService $audit)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('snapshot-id', InputArgument::REQUIRED, 'Existing snapshot identifier');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $id = filter_var($input->getArgument('snapshot-id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            $output->writeln('A positive snapshot identifier is required.');

            return Command::INVALID;
        }

        try {
            $output->writeln(json_encode($this->audit->audit($id), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);
        } catch (InvalidArgumentException $exception) {
            $output->writeln($exception->getMessage(), OutputInterface::OUTPUT_RAW);

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
