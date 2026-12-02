<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Command\PlanPilotInspectionCommand;
use App\Repository\Community\ReportTargetRepository;
use App\Repository\Routing\PilotRoutingRepository;
use App\Service\Pilot\InspectionPlanner;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class PilotInspectionTest extends KernelTestCase
{
    public function testWorklistUsesRealArchivedInfrastructureAndReportsActualFormGaps(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $repo = $container->get(PilotRoutingRepository::class);
        $planner = $container->get(InspectionPlanner::class);
        $targets = $container->get(ReportTargetRepository::class);
        $archive = $repo->read(new DateTimeImmutable('2026-12-02T00:00:00Z'), includeCommunity: false);
        $plan = $planner->create($archive);
        self::assertSame(1036, $plan['inventory']['segments']);
        self::assertSame(975, $plan['inventory']['endpoint_nodes']);
        self::assertEqualsWithDelta(12268531, $plan['inventory']['source_segment_length_mm'], 518);
        self::assertSame('06c7fde49bba480081e2f98df52b7ec3efadf1c0faa5aa009e4941ddd9f32435', $plan['source']['source_sha256']);
        self::assertLessThanOrEqual(30, $plan['sample']['segments']);
        self::assertGreaterThan(0, $plan['sample']['segments']);
        self::assertSame(0, $plan['sample']['inspected_segments']);
        self::assertSame([], $archive['observations']);
        self::assertSame($plan, $planner->create($archive));

        $gaps = 0;
        foreach ($plan['items'] as $item) {
            self::assertNotNull($targets->find($item['feature_id']));
            foreach ($item['checks'] as $check) {
                self::assertNull($check['value']);
                if ($check['synthetic_form_support'] !== 'available') {
                    ++$gaps;
                }
                if ($check['scope'] !== 'segment' && in_array($check['constraint'], ['kerb-height', 'obstruction'], true)) {
                    self::assertSame(
                        $targets->find($check['target_id']) === null ? 'point-unavailable' : 'available',
                        $check['synthetic_form_support'],
                    );
                }
            }
        }
        self::assertSame($gaps, $plan['sample']['entries_not_supported_by_synthetic_form']);
        self::assertGreaterThan(0, $gaps);

        $tester = new CommandTester(new PlanPilotInspectionCommand($repo, $planner, 'test'));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame($plan, json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR));
        self::assertSame(Command::INVALID, $tester->execute(['--per-stratum' => '0']));

        $prod = new CommandTester(new PlanPilotInspectionCommand($repo, $planner, 'prod'));
        self::assertSame(Command::INVALID, $prod->execute([]));
        self::assertStringNotContainsString('feature_id', $prod->getDisplay());
    }
}
