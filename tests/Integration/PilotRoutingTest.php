<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\DTO\Community\ObservationInput;
use App\DTO\Community\ReviewInput;
use App\DTO\Routing\MobilityProfile;
use App\Enum\Routing\UnknownPolicy;
use App\Repository\Community\ReportTargetRepository;
use App\Repository\Routing\PilotRoutingRepository;
use App\Service\Pilot\InspectionPlanner;
use App\Security\CommunityUserProvider;
use App\Service\Community\AccountProvisioner;
use App\Service\Community\ObservationService;
use App\Service\Routing\PilotGraphBuilder;
use App\Service\Routing\RoutingAuditService;
use App\Service\Routing\TraversalPolicy;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class PilotRoutingTest extends KernelTestCase
{
    public function testExactArchivedGraphIsBoundedAndNeverFieldVerified(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $builder = $container->get(PilotGraphBuilder::class);
        $at = new DateTimeImmutable('2026-12-02T00:00:00Z');
        $graph = $builder->build($at);
        self::assertSame('osm-archive', $graph->sourceKind);
        self::assertSame('06c7fde49bba480081e2f98df52b7ec3efadf1c0faa5aa009e4941ddd9f32435', $graph->provenance['source_sha256']);
        self::assertSame(1036, $graph->provenance['source_segments']);
        self::assertCount(975, $graph->nodes);
        self::assertCount(2072, $graph->arcs);
        self::assertSame($graph->revision, $builder->build($at)->revision);
        $length = 0;
        foreach ($graph->arcs as $arc) {
            $length += $arc->distanceMm;
            self::assertArrayHasKey($arc->from, $graph->nodes);
            self::assertArrayHasKey($arc->to, $graph->nodes);
            if (str_ends_with($arc->id, ':forward')) {
                $reverse = $graph->arcs[$arc->featureId.':reverse'];
                self::assertSame($arc->from, $reverse->to);
                self::assertSame($arc->to, $reverse->from);
                self::assertSame($arc->distanceMm, $reverse->distanceMm);
            }
        }
        self::assertEqualsWithDelta(24537062, $length, 1036);
        $audit = $container->get(RoutingAuditService::class)->audit($graph);
        self::assertFalse($audit['field_verified']);
        self::assertFalse($audit['live_navigation_available']);
        foreach ($audit['profiles'] as $modes) {
            self::assertSame(0, $modes['strict']['admitted_arcs']);
            self::assertGreaterThan(0, $modes['exploratory']['admitted_arcs']);
            self::assertLessThan(2072, $modes['exploratory']['admitted_arcs']);
            self::assertSame($modes['exploratory']['admitted_arcs'], $modes['exploratory']['admitted_unknown_arcs']);
            self::assertSame(2072, $modes['exploratory']['admitted_arcs'] + $modes['exploratory']['excluded_arcs']);
        }
        self::assertArrayNotHasKey('steps', $audit);
        self::assertArrayNotHasKey('features', $audit);
    }

    public function testLocalApprovedEvidenceChangesChecksWithoutChangingOsmAndIgnoresUiLimit(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $db = $container->get(Connection::class);
        $db->beginTransaction();

        try {
            $builder = $container->get(PilotGraphBuilder::class);
            $policy = $container->get(TraversalPolicy::class);
            $profile = MobilityProfile::named('wheelchair');
            $mode = UnknownPolicy::Exploratory;
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            // Same reference instant for before/after, later than the review
            // transaction timestamps. Only synthetic CI data enters this test.
            $asOf = $now->modify('+1 minute');
            $before = $builder->build($asOf);
            $archiveRepository = $container->get(PilotRoutingRepository::class);
            $planner = $container->get(InspectionPlanner::class);
            $blankInspectionBefore = $planner->create($archiveRepository->read($asOf, includeCommunity: false));
            $candidate = null;
            foreach ($before->arcs as $arc) {
                if (str_ends_with($arc->id, ':forward') && $arc->checks['width']->archivedValue === null
                    && $policy->assess($arc, $profile, $mode)->allowed) {
                    $candidate = $arc;
                    break;
                }
            }
            self::assertNotNull($candidate);
            $target = $container->get(ReportTargetRepository::class)->find($candidate->featureId);
            self::assertNotNull($target);
            $accounts = $container->get(AccountProvisioner::class);
            $provider = $container->get(CommunityUserProvider::class);
            $suffix = bin2hex(random_bytes(5));
            foreach (['routing-a-'.$suffix => false, 'routing-b-'.$suffix => false, 'routing-mod-'.$suffix => true] as $handle => $moderator) {
                $accounts->create($handle, 'synthetic-only-password', $moderator);
            }
            $author = $provider->loadUserByIdentifier('routing-a-'.$suffix);
            $second = $provider->loadUserByIdentifier('routing-b-'.$suffix);
            $moderator = $provider->loadUserByIdentifier('routing-mod-'.$suffix);
            $service = $container->get(ObservationService::class);
            $approve = ReviewInput::fromParameters(['outcome' => 'approved', 'reason' => 'reviewed']);
            $parameters = [
                'request_key' => bin2hex(random_bytes(16)), 'attribute' => 'width', 'value' => '700',
                'observed_at' => $now->modify('-2 hours')->format('Y-m-d\TH:i'),
            ];
            $older = $service->submit($second, $target, ObservationInput::fromParameters($parameters, 'pedestrian', $now));
            // Pending reports do not become routing evidence.
            self::assertSame($before->revision, $builder->build($asOf)->revision);
            $service->review($moderator, $older, $approve);
            $limited = $builder->build($asOf);
            self::assertSame('constraint-violation', $policy->assess($limited->arcs[$candidate->id], $profile, $mode)->blocked['width']);

            for ($i = 0; $i < 51; ++$i) {
                $id = $service->submit($author, $target, ObservationInput::fromParameters(array_replace($parameters, [
                    'request_key' => bin2hex(random_bytes(16)), 'value' => '1200',
                    'observed_at' => $now->modify('-1 hour')->format('Y-m-d\TH:i'),
                ]), 'pedestrian', $now));
                $service->review($moderator, $id, $approve);
            }
            $conflicted = $builder->build($asOf);
            self::assertSame(52, $conflicted->provenance['community_records']);
            // Active synthetic evidence must never enter or alter the blank worklist.
            $archiveOnly = $archiveRepository->read($asOf, includeCommunity: false);
            self::assertSame([], $archiveOnly['observations']);
            self::assertSame($blankInspectionBefore, $planner->create($archiveOnly));
            self::assertCount(52, $conflicted->arcs[$candidate->id]->checks['width']->reviewedValues);
            self::assertSame('conflict', $policy->assess($conflicted->arcs[$candidate->id], $profile, $mode)->blocked['width']);
            self::assertNotSame($before->revision, $conflicted->revision);
            self::assertSame($before->provenance['source_sha256'], $conflicted->provenance['source_sha256']);

            $correction = $service->submit($second, $target, ObservationInput::fromParameters(array_replace($parameters, [
                'request_key' => bin2hex(random_bytes(16)), 'value' => '1200', 'supersedes' => $older,
            ]), 'pedestrian', $now));
            self::assertSame($conflicted->revision, $builder->build($asOf)->revision);
            $service->review($moderator, $correction, $approve);
            $resolved = $builder->build($asOf);
            self::assertSame(52, $resolved->provenance['community_records']);
            $decision = $policy->assess($resolved->arcs[$candidate->id], $profile, $mode);
            self::assertTrue($decision->allowed);
            self::assertArrayNotHasKey('width', $decision->unknown);
            self::assertFalse($policy->assess($resolved->arcs[$candidate->id], $profile, UnknownPolicy::Strict)->allowed);

            $stale = $service->submit($author, $target, ObservationInput::fromParameters([
                'request_key' => bin2hex(random_bytes(16)), 'attribute' => 'obstruction', 'value' => 'present',
                'observed_at' => $now->modify('-2 days')->format('Y-m-d\TH:i'),
            ], 'pedestrian', $now));
            $service->review($moderator, $stale, $approve);
            $expired = $builder->build($asOf);
            self::assertSame('expired', $policy->assess($expired->arcs[$candidate->id], $profile, $mode)->unknown['obstruction']);

            $closure = $service->submit($author, $target, ObservationInput::fromParameters([
                'request_key' => bin2hex(random_bytes(16)), 'attribute' => 'obstruction', 'value' => 'present',
                'observed_at' => $now->modify('-1 minute')->format('Y-m-d\TH:i'),
            ], 'pedestrian', $now));
            $service->review($moderator, $closure, $approve);
            $closed = $builder->build($asOf);
            foreach ([':forward', ':reverse'] as $direction) {
                self::assertSame('constraint-violation', $policy->assess($closed->arcs[$candidate->featureId.$direction], $profile, $mode)->blocked['obstruction']);
            }
        } finally {
            $db->rollBack();
        }
    }
}
