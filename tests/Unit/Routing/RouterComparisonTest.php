<?php

declare(strict_types=1);

namespace App\Tests\Unit\Routing;

use App\DTO\Routing\MobilityProfile;
use App\DTO\Routing\RoutingGraph;
use App\Enum\Routing\UnknownPolicy;
use App\Service\Routing\DijkstraRouter;
use App\Service\Routing\SyntheticRoutingLab;
use App\Service\Routing\TraversalPolicy;
use PHPUnit\Framework\TestCase;

final class RouterComparisonTest extends TestCase
{
    public function testHeapSearchMatchesIndependentBellmanFordOnAllFixturePairs(): void
    {
        $lab = new SyntheticRoutingLab();
        $graphs = [$lab->graph()];
        // Deterministic directed multigraphs with cycles, ties and mixed evidence.
        for ($seed = 0; $seed < 5; ++$seed) {
            $nodes = ['N0','N1','N2','N3','N4','N5','N6','N7'];
            $arcs = [];
            foreach ($nodes as $i => $from) {
                foreach ($nodes as $j => $to) {
                    if ($i === $j || ($i * 17 + $j * 31 + $seed * 13) % 7 >= 3) {
                        continue;
                    }
                    $case = ($i + 3 * $j + $seed) % 5;
                    $overrides = match ($case) {
                        0 => ['width' => []],
                        1 => ['obstruction' => ['present']],
                        2 => ['direction' => ['forbidden']],
                        default => [],
                    };
                    $arcs[] = $lab->arc('e'.$i.'-'.$j, $from, $to, 1000 * (1 + ($i * 3 + $j + $seed) % 4), $overrides);
                }
            }
            $graphs[] = new RoutingGraph($nodes, $arcs, 'fixture', hash('sha256', json_encode([$nodes, $arcs], JSON_THROW_ON_ERROR)));
        }

        $policy = new TraversalPolicy();
        $router = new DijkstraRouter($policy);
        foreach ($graphs as $graph) {
            foreach (['wheelchair', 'stroller'] as $name) {
                $profile = MobilityProfile::named($name);
                foreach (UnknownPolicy::cases() as $mode) {
                    $weights = [];
                    foreach ($graph->arcs as $arc) {
                        $assessment = $policy->assess($arc, $profile, $mode);
                        if ($assessment->allowed) {
                            $weights[] = [$arc->from, $arc->to, $assessment->unknown === [] ? 0 : $arc->distanceMm, $arc->distanceMm];
                        }
                    }
                    foreach (array_keys($graph->nodes) as $start) {
                        $reference = $this->bellmanFord($weights, count($graph->nodes), $start);
                        foreach (array_keys($graph->nodes) as $goal) {
                            if ($start === $goal) {
                                continue;
                            }
                            $result = $router->find($graph, $start, $goal, $profile, $mode);
                            self::assertSame($reference[$goal] ?? null, $result->cost, $name.' '.$mode->value.' '.$start.'→'.$goal);
                            $distance = 0;
                            $unknown = 0;
                            $cursor = $start;
                            foreach ($result->steps as $step) {
                                self::assertSame($cursor, $step['arc']->from);
                                $cursor = $step['arc']->to;
                                $distance += $step['arc']->distanceMm;
                                $unknown += $step['assessment']->unknown === [] ? 0 : $step['arc']->distanceMm;
                                self::assertTrue($step['assessment']->allowed);
                            }
                            if ($result->cost !== null) {
                                self::assertSame($goal, $cursor);
                                self::assertSame([$unknown, $distance], $result->cost);
                            } else {
                                self::assertSame('no-route', $result->status);
                            }
                        }
                    }
                }
            }
        }
    }

    /** Independent relaxation algorithm; no heap, adjacency index or production cost comparison. */
    private function bellmanFord(array $weights, int $nodes, string $start): array
    {
        $distance = [$start => [0, 0]];
        for ($pass = 1; $pass < $nodes; ++$pass) {
            $changed = false;
            foreach ($weights as [$from, $to, $unknown, $total]) {
                if (!isset($distance[$from])) {
                    continue;
                }
                $a = $distance[$from][0] + $unknown;
                $b = $distance[$from][1] + $total;
                if (!isset($distance[$to]) || $a < $distance[$to][0] || ($a === $distance[$to][0] && $b < $distance[$to][1])) {
                    $distance[$to] = [$a, $b];
                    $changed = true;
                }
            }
            if (!$changed) {
                break;
            }
        }
        return $distance;
    }
}
