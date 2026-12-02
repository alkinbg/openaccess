<?php

declare(strict_types=1);

namespace App\Service\Pilot;

use App\DTO\Routing\RoutingGraph;
use App\DTO\Routing\Traversal;
use App\Enum\Community\ObservationAttribute;
use App\Enum\Routing\Constraint;
use App\Service\Routing\TraversalPolicy;
use InvalidArgumentException;

final class InspectionPlanner
{
    public const int REVISION = 1;
    public const array STRATA = [
        'steps-tag',
        'access-direction-barrier-tag',
        'crossing-kerb-tag',
        'dimension-grade-tag',
        'general',
    ];

    /**
     * A deterministic inspection inventory, not an itinerary or field evidence.
     * Raw archive values select diverse objects but never prefill measurements.
     *
     * @param array{snapshot: array, segments: list<array>, observations: list<array>} $archive
     */
    public function create(array $archive, int $perStratum = 6): array
    {
        $snapshot = $archive['snapshot'];
        if ($perStratum < 1 || $perStratum > 25
            || $archive['observations'] !== []
            || $archive['segments'] === []
            || count($archive['segments']) * 2 > RoutingGraph::MAX_ARCS
            || ($snapshot['source_license'] ?? null) !== 'ODbL-1.0'
            || !preg_match('/\A[a-f0-9]{64}\z/D', $snapshot['source_sha256'] ?? '')
            || !preg_match('/\A[a-f0-9]{64}\z/D', $snapshot['query_sha256'] ?? '')) {
            throw new InvalidArgumentException('Invalid archive-only inspection inventory or sample size.');
        }

        $groups = array_fill_keys(self::STRATA, []);
        $seen = [];
        $nodes = [];
        $totalLength = 0;
        foreach ($archive['segments'] as $segment) {
            $id = $segment['feature_id'];
            $from = $segment['from_id'];
            $to = $segment['to_id'];
            $metres = (float) $segment['metres'];
            if (!preg_match('/\Aw[1-9][0-9]{0,18}-[0-9]{1,6}\z/D', $id)
                || !preg_match('/\An[1-9][0-9]{0,18}\z/D', $from)
                || !preg_match('/\An[1-9][0-9]{0,18}\z/D', $to)
                || $from === $to || isset($seen[$id]) || !is_finite($metres)
                || $metres <= 0 || $metres > 100000) {
                throw new InvalidArgumentException('Invalid or duplicate archived segment.');
            }
            $seen[$id] = true;
            $nodes[$from] = $nodes[$to] = true;
            $distance = max(1, (int) round($metres * 1000));
            $totalLength += $distance;
            $tags = $this->tags($segment['tags']);
            $fromTags = $this->tags($segment['from_tags']);
            $toTags = $this->tags($segment['to_tags']);
            $stratum = $this->stratum($tags, $fromTags, $toTags);
            $groups[$stratum][] = [
                'feature_id' => $id,
                'from_node' => $from,
                'to_node' => $to,
                'archived_length_mm' => $distance,
                'stratum' => $stratum,
                'from_selectable' => $this->pointSelectable($fromTags),
                'to_selectable' => $this->pointSelectable($toTags),
                'rank' => hash('sha256', $snapshot['source_sha256'].'|'.self::REVISION.'|'.$id),
            ];
        }
        if (count($nodes) > RoutingGraph::MAX_NODES) {
            throw new InvalidArgumentException('Inspection inventory exceeds its node bound.');
        }

        $items = [];
        $counts = [];
        $sampleNodes = [];
        $sampleLength = 0;
        $checksTotal = 0;
        $formGaps = 0;
        foreach ($groups as $stratum => $group) {
            $selected = $this->sample($group, $perStratum);
            $counts[$stratum] = ['inventory' => count($group), 'selected' => count($selected)];
            foreach ($selected as $segment) {
                $sampleNodes[$segment['from_node']] = $sampleNodes[$segment['to_node']] = true;
                $sampleLength += $segment['archived_length_mm'];
                $checks = $this->checks($segment);
                $checksTotal += count($checks);
                foreach ($checks as $check) {
                    if ($check['synthetic_form_support'] !== 'available') {
                        ++$formGaps;
                    }
                }
                unset($segment['rank'], $segment['from_selectable'], $segment['to_selectable']);
                $items[] = $segment + ['inspection_status' => 'not-inspected', 'checks' => $checks];
            }
        }

        // Explicit allowlist: never serialize arbitrary repository rows, account
        // identifiers, editor tags, contributor evidence or populated field notes.
        $plan = [
            'kind' => 'archive-inspection-worklist',
            'plan_revision' => self::REVISION,
            'routing_policy_revision' => TraversalPolicy::REVISION,
            'source' => [
                'source_sha256' => $snapshot['source_sha256'],
                'query_sha256' => $snapshot['query_sha256'],
                'source_base_at' => $snapshot['source_base_at'],
                'license' => $snapshot['source_license'],
                'attribution' => $snapshot['attribution'],
            ],
            'field_verified' => false,
            'live_navigation_available' => false,
            'collection_authorized' => false,
            'sampling' => 'deterministic-tag-strata-not-a-representative-population-sample',
            'requested_per_stratum' => $perStratum,
            'inventory' => [
                'segments' => count($seen),
                'endpoint_nodes' => count($nodes),
                'source_segment_length_mm' => $totalLength,
            ],
            'sample' => [
                'segments' => count($items),
                'endpoint_nodes' => count($sampleNodes),
                'source_segment_length_mm' => $sampleLength,
                'planned_check_entries' => $checksTotal,
                'entries_not_supported_by_synthetic_form' => $formGaps,
                'inspected_segments' => 0,
            ],
            'strata' => $counts,
            'items' => $items,
        ];

        return $plan + ['plan_sha256' => hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))];
    }

    private function tags(string $json): array
    {
        $tags = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($tags)) {
            throw new InvalidArgumentException('Invalid archived tags.');
        }

        return $tags;
    }

    private function stratum(array $tags, array $from, array $to): string
    {
        if (($tags['highway'] ?? null) === 'steps' || isset($tags['step_count'])) {
            return 'steps-tag';
        }
        foreach ([$tags, $from, $to] as $set) {
            if (array_intersect_key($set, array_fill_keys(['foot', 'access', 'foot:conditional', 'access:conditional', 'oneway', 'oneway:foot', 'wheelchair', 'barrier'], true)) !== []) {
                return 'access-direction-barrier-tag';
            }
        }
        foreach ([$tags, $from, $to] as $set) {
            if (($set['highway'] ?? null) === 'crossing' || ($set['footway'] ?? null) === 'crossing'
                || isset($set['kerb']) || isset($set['kerb:height'])) {
                return 'crossing-kerb-tag';
            }
        }
        if (isset($tags['width']) || isset($tags['incline'])) {
            return 'dimension-grade-tag';
        }

        return 'general';
    }

    private function pointSelectable(array $tags): bool
    {
        // Mirrors the current point-target filter in ReportTargetRepository.
        // Integration tests compare every planned endpoint against that repo.
        return ($tags['highway'] ?? null) === 'crossing'
            || array_intersect_key($tags, array_fill_keys(['kerb', 'kerb:height', 'barrier', 'wheelchair'], true)) !== [];
    }

    private function sample(array $group, int $limit): array
    {
        usort($group, static fn (array $a, array $b): int => [$a['rank'], $a['feature_id']] <=> [$b['rank'], $b['feature_id']]);
        $selected = [];
        $ways = [];
        $remaining = [];
        foreach ($group as $item) {
            $way = explode('-', $item['feature_id'], 2)[0];
            if (isset($ways[$way])) {
                $remaining[] = $item;
                continue;
            }
            $selected[] = $item;
            $ways[$way] = true;
            if (count($selected) === $limit) {
                return $selected;
            }
        }

        return [...$selected, ...array_slice($remaining, 0, $limit - count($selected))];
    }

    private function checks(array $segment): array
    {
        $checks = [];
        foreach (Traversal::CHECKS as $key => $constraint) {
            $scope = str_starts_with($key, 'from_') ? 'from' : (str_starts_with($key, 'to_') ? 'to' : 'segment');
            $target = match ($scope) {
                'from' => $segment['from_node'],
                'to' => $segment['to_node'],
                default => $segment['feature_id'],
            };
            $category = $scope === 'segment' ? 'pedestrian' : 'point';
            $attribute = ObservationAttribute::tryFrom($constraint->value);
            $support = match (true) {
                $attribute === null || !$attribute->appliesTo($category) => 'attribute-unavailable',
                $scope !== 'segment' && !$segment[$scope.'_selectable'] => 'point-unavailable',
                default => 'available',
            };
            $directions = $constraint === Constraint::Direction ? ['forward', 'reverse'] : [
                $constraint === Constraint::Incline ? 'source-node-order' : null,
            ];
            foreach ($directions as $direction) {
                $checks[] = [
                    'scope' => $scope,
                    'target_id' => $target,
                    'constraint' => $constraint->value,
                    'direction' => $direction,
                    'unit' => $attribute?->unit() ?? 'code',
                    'state' => 'not-inspected',
                    'value' => null,
                    'synthetic_form_support' => $support,
                ];
            }
        }

        return $checks;
    }
}
