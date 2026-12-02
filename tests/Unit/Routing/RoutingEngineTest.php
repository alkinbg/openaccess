<?php

declare(strict_types=1);

namespace App\Tests\Unit\Routing;

use App\DTO\Routing\ConstraintEvidence;
use App\DTO\Routing\MobilityProfile;
use App\DTO\Routing\RoutingGraph;
use App\DTO\Routing\Traversal;
use App\Enum\Routing\Constraint;
use App\Enum\Routing\UnknownPolicy;
use App\Service\Routing\DijkstraRouter;
use App\Service\Routing\SyntheticRoutingLab;
use App\Service\Routing\TraversalPolicy;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RoutingEngineTest extends TestCase
{
    #[DataProvider('scenarios')]
    public function testSyntheticScenarios(string $scenario, string $profileName, UnknownPolicy $mode, ?array $cost, array $arcIds): void
    {
        $lab = new SyntheticRoutingLab();
        $graph = $lab->graph();
        [$from, $to] = $lab->endpoints($scenario);
        $profile = MobilityProfile::named($profileName);
        $router = new DijkstraRouter(new TraversalPolicy());
        $result = $router->find($graph, $from, $to, $profile, $mode);

        self::assertSame($cost === null ? 'no-route' : 'candidate', $result->status);
        self::assertSame($cost, $result->cost);
        self::assertSame($arcIds, array_map(static fn (array $step): string => $step['arc']->id, $result->steps));
        self::assertSame($graph->revision, $result->graphRevision);
        $cursor = $from;
        foreach ($result->steps as $step) {
            self::assertSame($cursor, $step['arc']->from);
            self::assertTrue($step['assessment']->allowed);
            self::assertSame([], $step['assessment']->blocked);
            if ($mode === UnknownPolicy::Strict) {
                self::assertSame([], $step['assessment']->unknown);
            }
            $cursor = $step['arc']->to;
        }
        if ($cost !== null) {
            self::assertSame($to, $cursor);
        }
    }

    public static function scenarios(): iterable
    {
        foreach (UnknownPolicy::cases() as $mode) {
            yield ['detour', 'wheelchair', $mode, [0, 240000], ['ab', 'bd']];
            yield ['closure', 'wheelchair', $mode, null, []];
            yield ['uphill', 'wheelchair', $mode, [0, 30000], ['pq']];
            yield ['downhill', 'wheelchair', $mode, null, []];
            yield ['downhill', 'stroller', $mode, [0, 30000], ['qp']];
            yield ['one-way', 'wheelchair', $mode, [0, 10000], ['yz']];
            yield ['reverse-one-way', 'wheelchair', $mode, null, []];
            yield ['disconnected', 'wheelchair', $mode, null, []];
            yield ['conflict', 'wheelchair', $mode, null, []];
        }
        yield ['unknown-only', 'wheelchair', UnknownPolicy::Strict, null, []];
        yield ['unknown-only', 'wheelchair', UnknownPolicy::Exploratory, [20000, 20000], ['du']];
        yield ['expired-closure', 'wheelchair', UnknownPolicy::Strict, null, []];
        yield ['expired-closure', 'wheelchair', UnknownPolicy::Exploratory, [25000, 25000], ['dk']];
    }

    #[DataProvider('knownViolations')]
    public function testKnownViolationsNeverBecomeUnknown(string $key, int|string $value): void
    {
        $arc = (new SyntheticRoutingLab())->arc('test', 'A', 'B', 1000, [$key => [$value]]);
        foreach (UnknownPolicy::cases() as $mode) {
            $decision = (new TraversalPolicy())->assess($arc, MobilityProfile::named('wheelchair'), $mode);
            self::assertFalse($decision->allowed);
            self::assertSame('constraint-violation', $decision->blocked[$key]);
        }
    }

    public static function knownViolations(): iterable
    {
        yield ['width', 899];
        yield ['incline', 61];
        yield ['incline', -31];
        yield ['surface', 'gravel'];
        yield ['steps', 1];
        yield ['access', 'forbidden'];
        yield ['direction', 'forbidden'];
        yield ['wheelchair', 'forbidden'];
        yield ['barrier', 'blocked'];
        yield ['obstruction', 'present'];
        yield ['from_access', 'forbidden'];
        yield ['to_access', 'forbidden'];
        yield ['from_kerb', 21];
        yield ['to_kerb', 21];
        yield ['from_barrier', 'blocked'];
        yield ['to_barrier', 'blocked'];
        yield ['from_obstruction', 'present'];
        yield ['to_obstruction', 'present'];
        yield ['to_wheelchair', 'forbidden'];
    }

    public function testArchiveOnlyAndExpiredEvidenceRemainUnknown(): void
    {
        $lab = new SyntheticRoutingLab();
        $arc = $lab->arc('test', 'A', 'B', 1000);
        $checks = $arc->checks;
        $checks['width'] = new ConstraintEvidence(Constraint::Width, 'test', 1200);
        $checks['obstruction'] = new ConstraintEvidence(Constraint::Obstruction, 'test', expired: true);
        $arc = new Traversal('test', 'test', 'A', 'B', 1000, $checks);
        $policy = new TraversalPolicy();
        $profile = MobilityProfile::named('wheelchair');
        self::assertFalse($policy->assess($arc, $profile, UnknownPolicy::Strict)->allowed);
        $decision = $policy->assess($arc, $profile, UnknownPolicy::Exploratory);
        self::assertTrue($decision->allowed);
        self::assertSame(['width' => 'archive-only', 'obstruction' => 'expired'], $decision->unknown);
        self::assertSame([1000, 1000], $decision->cost(1000));
    }

    public function testArchivedRestrictionCannotBeOverriddenByPositiveReview(): void
    {
        $arc = (new SyntheticRoutingLab())->arc('test', 'A', 'B', 1000);
        $checks = $arc->checks;
        $checks['width'] = new ConstraintEvidence(Constraint::Width, 'test', 700, [1200]);
        $checks['access'] = new ConstraintEvidence(Constraint::Access, 'test', 'forbidden', ['allowed']);
        $checks['direction'] = new ConstraintEvidence(Constraint::Direction, 'test', requiresReview: true, reviewedValues: ['allowed']);
        $decision = (new TraversalPolicy())->assess(new Traversal('test', 'test', 'A', 'B', 1000, $checks), MobilityProfile::named('wheelchair'), UnknownPolicy::Exploratory);
        self::assertFalse($decision->allowed);
        self::assertSame('archived-restriction', $decision->blocked['width']);
        self::assertSame('archived-restriction', $decision->blocked['access']);
        self::assertSame('review-required', $decision->blocked['direction']);
    }

    public function testAgreementAndDisagreementAreExplicit(): void
    {
        $lab = new SyntheticRoutingLab();
        $arc = $lab->arc('test', 'A', 'B', 1000, ['width' => [1100, 1200]]);
        $decision = (new TraversalPolicy())->assess($arc, MobilityProfile::named('wheelchair'), UnknownPolicy::Exploratory);
        self::assertFalse($decision->allowed);
        self::assertSame('conflict', $decision->blocked['width']);
        $arc = $lab->arc('test', 'A', 'B', 1000, ['width' => [1200, 1200]]);
        self::assertTrue((new TraversalPolicy())->assess($arc, MobilityProfile::named('wheelchair'), UnknownPolicy::Strict)->allowed);
    }

    public function testLexicographicPreferenceAndStableTieBreaking(): void
    {
        $lab = new SyntheticRoutingLab();
        $arcs = [
            $lab->arc('ab', 'A', 'B', 10000, ['width' => []]),
            $lab->arc('bd', 'B', 'D', 1000),
            $lab->arc('ac', 'A', 'C', 20000),
            $lab->arc('cd', 'C', 'D', 5000, ['width' => []]),
            $lab->arc('ae', 'A', 'E', 20000),
            $lab->arc('ed', 'E', 'D', 5000, ['width' => []]),
        ];
        $router = new DijkstraRouter(new TraversalPolicy());
        foreach ([$arcs, array_reverse($arcs)] as $ordered) {
            $graph = new RoutingGraph(['A', 'B', 'C', 'D', 'E'], $ordered, 'fixture', str_repeat('a', 64));
            $route = $router->find($graph, 'A', 'D', MobilityProfile::named('wheelchair'), UnknownPolicy::Exploratory);
            self::assertSame([5000, 25000], $route->cost);
            self::assertSame(['ac', 'cd'], array_map(static fn (array $step): string => $step['arc']->id, $route->steps));
        }
    }

    public function testMissingRequiredCheckIsNotSilentlyCompatible(): void
    {
        $arc = (new SyntheticRoutingLab())->arc('test', 'A', 'B', 1000);
        $checks = $arc->checks;
        unset($checks['to_kerb']);
        $this->expectException(InvalidArgumentException::class);
        new Traversal('test', 'test', 'A', 'B', 1000, $checks);
    }

    public function testUnknownAndIdenticalEndpointsAreNotRoutes(): void
    {
        $graph = (new SyntheticRoutingLab())->graph();
        $router = new DijkstraRouter(new TraversalPolicy());
        $profile = MobilityProfile::named('wheelchair');
        $result = $router->find($graph, 'A', 'A', $profile, UnknownPolicy::Strict);
        self::assertSame('same-endpoint', $result->status);
        self::assertNull($result->cost);
        $this->expectException(InvalidArgumentException::class);
        $router->find($graph, 'A', 'missing', $profile, UnknownPolicy::Exploratory);
    }

    public function testNoRouteReportsSearchExclusionsNotAnAccessiblePath(): void
    {
        $lab = new SyntheticRoutingLab();
        $result = (new DijkstraRouter(new TraversalPolicy()))->find($lab->graph(), 'D', 'X', MobilityProfile::named('wheelchair'), UnknownPolicy::Exploratory);
        self::assertSame('no-route', $result->status);
        self::assertNull($result->distanceMm());
        self::assertSame([], $result->steps);
        self::assertGreaterThanOrEqual(1, $result->exclusions['constraint-violation']);
    }
}
