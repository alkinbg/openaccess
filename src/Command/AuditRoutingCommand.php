<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Routing\PilotGraphBuilder;
use App\Service\Routing\RoutingAuditService;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:routing:audit', description: 'Aggregate local routing research over the archived pilot (no directions)')]
final class AuditRoutingCommand extends Command
{
    public function __construct(
        private readonly PilotGraphBuilder $builder,
        private readonly RoutingAuditService $audit,
        #[Autowire('%kernel.environment%')] private readonly string $environment,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('as-of', null, InputOption::VALUE_REQUIRED, 'Reference instant in UTC, YYYY-MM-DDTHH:MM:SSZ');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!in_array($this->environment, ['dev', 'test'], true)) {
            $output->writeln('<error>Routing research is available only in dev/test.</error>');
            return Command::INVALID;
        }
        $raw = $input->getOption('as-of');
        try {
            $zone = new DateTimeZone('UTC');
            $asOf = $raw === null ? new DateTimeImmutable('now', $zone)
                : DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', (string) $raw, $zone);
            if (!$asOf || ($raw !== null && $asOf->format('Y-m-d\TH:i:s\Z') !== $raw)) {
                throw new InvalidArgumentException('Invalid UTC reference instant.');
            }
            $result = $this->audit->audit($this->builder->build($asOf));
        } catch (InvalidArgumentException|\RuntimeException $exception) {
            $output->writeln('<error>'.$exception->getMessage().'</error>');
            return Command::FAILURE;
        }
        $output->writeln(json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }
}
