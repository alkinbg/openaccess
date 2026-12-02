<?php

declare(strict_types=1);

namespace App\Service\Routing;

use App\DTO\Routing\ConstraintEvidence;
use App\DTO\Routing\RoutingGraph;
use App\DTO\Routing\Traversal;
use App\Enum\Routing\Constraint;
use InvalidArgumentException;

final class SyntheticRoutingLab
{
    public const array SCENARIOS = [
        'detour' => ['A', 'D'],
        'unknown-only' => ['D', 'U'],
        'closure' => ['D', 'X'],
        'uphill' => ['P', 'Q'],
        'downhill' => ['Q', 'P'],
        'one-way' => ['Y', 'Z'],
        'reverse-one-way' => ['Z', 'Y'],
        'disconnected' => ['A', 'I'],
        'conflict' => ['D', 'J'],
        'expired-closure' => ['D', 'K'],
    ];

    public function graph(): RoutingGraph
    {
        $arcs = [
            $this->arc('ab', 'A', 'B', 120000),
            $this->arc('bd', 'B', 'D', 120000),
            $this->arc('ac', 'A', 'C', 40000, ['width' => []]),
            $this->arc('cd', 'C', 'D', 60000),
            $this->arc('ae', 'A', 'E', 20000, ['steps' => [3]]),
            $this->arc('ed', 'E', 'D', 20000),
            $this->arc('du', 'D', 'U', 20000, ['width' => []]),
            $this->arc('dx', 'D', 'X', 20000, ['obstruction' => ['present']]),
            $this->arc('pq', 'P', 'Q', 30000, ['incline' => [40]]),
            $this->arc('qp', 'Q', 'P', 30000, ['incline' => [-40]]),
            $this->arc('yz', 'Y', 'Z', 10000),
            $this->arc('zy', 'Z', 'Y', 10000, ['direction' => ['forbidden']]),
            $this->arc('dj', 'D', 'J', 15000, ['width' => [700, 1200]]),
            $this->arc('dk', 'D', 'K', 25000, ['obstruction' => []], ['obstruction']),
        ];
        $nodes = ['A','B','C','D','E','U','X','P','Q','Y','Z','I','J','K'];
        $provenance = ['scenario_set' => 'synthetic-routing-v1', 'policy_revision' => TraversalPolicy::REVISION];
        return new RoutingGraph(
            $nodes,
            $arcs, 'fixture',
            hash('sha256', json_encode([$nodes, $arcs, self::SCENARIOS, $provenance], JSON_THROW_ON_ERROR)),
            $provenance,
        );
    }

    /** @return array{string,string} */
    public function endpoints(string $scenario): array
    {
        return self::SCENARIOS[$scenario] ?? throw new InvalidArgumentException('Unknown lab scenario.');
    }

    /** @param array<string, list<int|string>> $overrides @param list<string> $expired */
    public function arc(string $id, string $from, string $to, int $distance, array $overrides = [], array $expired = []): Traversal
    {
        $checks = [];
        foreach (Traversal::CHECKS as $key => $constraint) {
            $default = match ($constraint) {
                Constraint::Access, Constraint::Direction, Constraint::Wheelchair => 'allowed',
                Constraint::Barrier => 'clear',
                Constraint::Obstruction => 'absent',
                Constraint::Width => 1200,
                Constraint::Incline, Constraint::KerbHeight, Constraint::Steps => 0,
                Constraint::Surface => 'paved',
            };
            $target = str_starts_with($key, 'from_') ? $from : (str_starts_with($key, 'to_') ? $to : $id);
            $checks[$key] = new ConstraintEvidence(
                $constraint, $target, reviewedValues: $overrides[$key] ?? [$default],
                expired: in_array($key, $expired, true), sources: ['synthetic:'.$target.':'.$constraint->value],
            );
        }
        return new Traversal($id, $id, $from, $to, $distance, $checks);
    }
}
