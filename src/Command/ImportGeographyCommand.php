<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Mapping\GeographicAuditService;
use App\Service\Mapping\OsmImportService;
use App\Service\Mapping\OsmSnapshotReader;
use App\Service\Mapping\PilotArea;
use App\Service\Mapping\PbfSnapshotProvenance;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:geo:import', description: 'Import and audit a bounded local OSM snapshot')]
final class ImportGeographyCommand extends Command
{
    public function __construct(
        private readonly OsmSnapshotReader $reader,
        private readonly OsmImportService $importer,
        private readonly GeographicAuditService $audit,
        private readonly PbfSnapshotProvenance $pbfProvenance,
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('snapshot', InputArgument::REQUIRED, 'Local OSM snapshot JSON file')
            ->addOption('fixture', null, InputOption::VALUE_NONE, 'Explicitly import synthetic test data')
            ->addOption('source-manifest', null, InputOption::VALUE_REQUIRED, 'Required provenance manifest for PBF-derived snapshots')
            ->addOption('extraction-spec', null, InputOption::VALUE_REQUIRED, 'Required original archived extraction specification for PBF-derived snapshots');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $fixture = (bool) $input->getOption('fixture');
            $snapshot = $this->reader->read((string) $input->getArgument('snapshot'), $fixture);
            $manifestPath = $input->getOption('source-manifest');
            $specificationPath = $input->getOption('extraction-spec');
            if ($snapshot->sourceMethod !== 'geofabrik-pbf' && ($manifestPath !== null || $specificationPath !== null)) {
                throw new InvalidArgumentException('PBF provenance options are only valid for PBF-derived snapshots.');
            }

            $queryHash = match ($snapshot->sourceMethod) {
                'fixture' => hash('sha256', 'openaccess synthetic fixture v1'),
                'overpass' => hash_file('sha256', $this->projectDir.'/'.PilotArea::QUERY),
                'geofabrik-pbf' => $this->pbfProvenance->verify(
                    (string) $manifestPath,
                    $snapshot,
                    (string) $specificationPath,
                ),
                default => throw new InvalidArgumentException('Unsupported snapshot source method.'),
            };
            if ($queryHash === false) {
                throw new InvalidArgumentException('Pilot extraction specification is unavailable.');
            }

            $id = $this->importer->import($snapshot, $queryHash);
            $output->writeln(json_encode($this->audit->audit($id), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        } catch (InvalidArgumentException $exception) {
            $output->writeln('Import rejected: '.$exception->getMessage(), OutputInterface::OUTPUT_RAW);

            return Command::FAILURE;
        }
    }
}
