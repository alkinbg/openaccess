<?php

declare(strict_types=1);

namespace App\Service\Routing;

use App\DTO\Routing\MobilityProfile;
use App\DTO\Routing\RoutingGraph;
use App\Enum\Routing\UnknownPolicy;

final readonly class RoutingAuditService
{
    public function __construct(private TraversalPolicy $policy, private DijkstraRouter $router)
    {
    }

    /** Aggregate diagnostics only; never emit actual paths, endpoints or directions. */
    public function audit(RoutingGraph $graph): array
    {
        $results = [];
        $arcs = array_values($graph->arcs);
        $samples = [];
        $stride = max(1, (int) ceil(count($arcs) / 8));
        for ($i = 0; $i < count($arcs); $i += $stride) {
            $samples[] = [$arcs[$i]->from, $arcs[$i]->to];
        }

        foreach (['wheelchair', 'stroller'] as $name) {
            $profile = MobilityProfile::named($name);
            foreach (UnknownPolicy::cases() as $mode) {
                $counts = ['admitted_arcs' => 0, 'admitted_unknown_arcs' => 0, 'excluded_arcs' => 0, 'admitted_unknown_mm' => 0];
                $reasons = [];
                foreach ($arcs as $arc) {
                    $assessment = $this->policy->assess($arc, $profile, $mode);
                    if ($assessment->allowed) {
                        ++$counts['admitted_arcs'];
                        if ($assessment->unknown !== []) {
                            ++$counts['admitted_unknown_arcs'];
                            $counts['admitted_unknown_mm'] += $arc->distanceMm;
                        }
                    } else {
                        ++$counts['excluded_arcs'];
                    }
                    // Count each reason at most once per arc, not once per check.
                    foreach (array_unique([...array_values($assessment->unknown), ...array_values($assessment->blocked)]) as $reason) {
                        $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
                    }
                }
                $reachable = 0;
                foreach ($samples as [$start, $goal]) {
                    if ($this->router->find($graph, $start, $goal, $profile, $mode)->status === 'candidate') {
                        ++$reachable;
                    }
                }
                ksort($reasons);
                $results[$name][$mode->value] = $counts + [
                    'arc_reason_counts' => $reasons,
                    'sample_searches' => count($samples),
                    'sample_candidates' => $reachable,
                ];
            }
        }

        return [
            'source_kind' => $graph->sourceKind,
            'graph_revision' => $graph->revision,
            'provenance' => $graph->provenance,
            'nodes' => count($graph->nodes),
            'directed_arcs' => count($arcs),
            'profiles' => $results,
            'field_verified' => false,
            'live_navigation_available' => false,
        ];
    }
}
