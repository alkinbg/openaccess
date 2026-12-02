<?php

declare(strict_types=1);

namespace App\Service\Routing;

use App\DTO\Routing\MobilityProfile;
use App\DTO\Routing\RouteResult;
use App\DTO\Routing\RoutingGraph;
use App\Enum\Routing\UnknownPolicy;
use InvalidArgumentException;
use SplPriorityQueue;

final readonly class DijkstraRouter
{
    public function __construct(private TraversalPolicy $policy)
    {
    }

    public function find(RoutingGraph $graph, string $start, string $goal, MobilityProfile $profile, UnknownPolicy $mode): RouteResult
    {
        if (!isset($graph->nodes[$start], $graph->nodes[$goal])) {
            throw new InvalidArgumentException('Both exact graph endpoints must exist.');
        }
        if ($start === $goal) {
            return new RouteResult('same-endpoint', $graph->revision, $mode);
        }

        $queue = new SplPriorityQueue();
        $queue->setExtractFlags(SplPriorityQueue::EXTR_DATA);
        $sequence = 0;
        $best = [$start => [0, 0]];
        $previous = [];
        $exclusions = [];
        $queue->insert(['node' => $start, 'cost' => [0, 0]], [0, 0, 0]);

        while (!$queue->isEmpty()) {
            $entry = $queue->extract();
            $node = $entry['node'];
            $cost = $entry['cost'];
            if ($best[$node] !== $cost) {
                continue;
            }
            if ($node === $goal) {
                $steps = [];
                while ($node !== $start) {
                    $step = $previous[$node];
                    $steps[] = $step;
                    $node = $step['arc']->from;
                }
                return new RouteResult('candidate', $graph->revision, $mode, array_reverse($steps), $cost);
            }

            foreach ($graph->outgoing[$node] as $arc) {
                $assessment = $this->policy->assess($arc, $profile, $mode);
                if (!$assessment->allowed) {
                    $reasons = array_values($assessment->blocked);
                    if ($mode === UnknownPolicy::Strict) {
                        $reasons = [...$reasons, ...array_values($assessment->unknown)];
                    }
                    foreach (array_unique($reasons) as $reason) {
                        $exclusions[$reason] = ($exclusions[$reason] ?? 0) + 1;
                    }
                    continue;
                }
                $weight = $assessment->cost($arc->distanceMm);
                $next = [$cost[0] + $weight[0], $cost[1] + $weight[1]];
                if (isset($best[$arc->to]) && $next >= $best[$arc->to]) {
                    continue;
                }
                $best[$arc->to] = $next;
                $previous[$arc->to] = ['arc' => $arc, 'assessment' => $assessment];
                // SPL is a max heap; negate the lexicographic cost and add a
                // stable sequence to break ties in sorted traversal order.
                $queue->insert(['node' => $arc->to, 'cost' => $next], [-$next[0], -$next[1], -(++$sequence)]);
            }
        }

        ksort($exclusions);
        return new RouteResult('no-route', $graph->revision, $mode, exclusions: $exclusions);
    }
}
