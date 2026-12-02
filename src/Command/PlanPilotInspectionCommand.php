<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\Routing\PilotRoutingRepository;
use App\Service\Pilot\InspectionPlanner;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:pilot:plan-inspection', description: 'Build an archive-only infrastructure inspection worklist (no route or field observations)')]
final class PlanPilotInspectionCommand extends Command
{
    public function __construct(
        private readonly PilotRoutingRepository $repository,
        private readonly InspectionPlanner $planner,
        #[Autowire('%kernel.environment%')] private readonly string $environment,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('per-stratum', null, InputOption::VALUE_REQUIRED, 'Requested items per tag stratum, 1–25', '6');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!in_array($this->environment, ['dev', 'test'], true)) {
            $output->writeln('<error>Inspection planning is available only in dev/test.</error>');
            return Command::INVALID;
        }
        $count = filter_var($input->getOption('per-stratum'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 25]]);
        if ($count === false) {
            $output->writeln('<error>Choose 1–25 items per stratum.</error>');
            return Command::INVALID;
        }

        try {
            $archive = $this->repository->read(new DateTimeImmutable('now', new DateTimeZone('UTC')), includeCommunity: false);
            $plan = $this->planner->create($archive, $count);
        } catch (InvalidArgumentException|\RuntimeException|\JsonException $exception) {
            $output->writeln('<error>'.$exception->getMessage().'</error>');
            return Command::FAILURE;
        }
        $output->writeln(json_encode($plan, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }
}
