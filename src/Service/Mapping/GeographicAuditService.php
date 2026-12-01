<?php

declare(strict_types=1);

namespace App\Service\Mapping;

use Doctrine\DBAL\Connection;
use InvalidArgumentException;

final readonly class GeographicAuditService
{
    private const array WAY_ATTRIBUTES = [
        'surface', 'smoothness', 'width', 'incline', 'wheelchair', 'foot', 'access', 'ramp', 'ramp:wheelchair',
    ];

    public function __construct(private Connection $connection)
    {
    }

    /** @return array<string, mixed> */
    public function audit(int $snapshotId): array
    {
        $params = ['id' => $snapshotId];
        $snapshot = $this->connection->fetchAssociative(<<<'SQL'
            SELECT id, area_key, source_kind, source_sha256, query_sha256, importer_revision,
                   to_char(source_base_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') AS source_base_at,
                   source_license, attribution, skipped_outside_edges, skipped_zero_length_edges,
                   ST_XMin(bounds) AS west, ST_YMin(bounds) AS south, ST_XMax(bounds) AS east, ST_YMax(bounds) AS north
            FROM geo_snapshot WHERE id = :id
            SQL, $params);
        if ($snapshot === false) {
            throw new InvalidArgumentException('Snapshot not found.');
        }

        $wayCounts = $this->connection->fetchAssociative(<<<'SQL'
            SELECT COUNT(*) AS all_ways,
                   COUNT(*) FILTER (WHERE category = 'pedestrian') AS pedestrian_ways,
                   COUNT(*) FILTER (WHERE category = 'area') AS area_ways,
                   COUNT(*) FILTER (WHERE category = 'road_context') AS road_context_ways,
                   COUNT(*) FILTER (WHERE category = 'road_context' AND (
                       jsonb_exists(tags, 'sidewalk') OR jsonb_exists(tags, 'sidewalk:left') OR
                       jsonb_exists(tags, 'sidewalk:right') OR jsonb_exists(tags, 'sidewalk:both')
                   )) AS road_ways_with_sidewalk_tag
            FROM geo_way WHERE snapshot_id = :id
            SQL, $params);
        $nodeCounts = $this->connection->fetchAssociative(<<<'SQL'
            SELECT COUNT(*) AS nodes_inside,
                   COUNT(*) FILTER (WHERE n.tags->>'highway' = 'crossing') AS crossing_nodes,
                   COUNT(*) FILTER (WHERE jsonb_exists(n.tags, 'kerb') OR jsonb_exists(n.tags, 'kerb:height')) AS kerb_tagged_nodes,
                   COUNT(*) FILTER (WHERE jsonb_exists(n.tags, 'wheelchair')) AS wheelchair_tagged_nodes,
                   COUNT(*) FILTER (WHERE jsonb_exists(n.tags, 'barrier')) AS barrier_tagged_nodes
            FROM geo_node n JOIN geo_snapshot s ON s.id = n.snapshot_id
            WHERE n.snapshot_id = :id AND ST_Covers(s.bounds, n.geom)
            SQL, $params);
        $allNodes = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM geo_node WHERE snapshot_id = :id',
            $params,
        );
        $allLinearEdges = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM geo_segment WHERE snapshot_id = :id',
            $params,
        );
        $geometry = $this->connection->fetchAssociative(<<<'SQL'
            WITH grouped AS (
                SELECT LEAST(ST_AsEWKB(s.geom), ST_AsEWKB(ST_Reverse(s.geom))) AS shape,
                       COUNT(*) AS occurrences, MAX(ST_Length(s.geom::geography)) AS metres
                FROM geo_segment s JOIN geo_way w ON w.snapshot_id = s.snapshot_id AND w.osm_id = s.way_id
                WHERE s.snapshot_id = :id AND w.category = 'pedestrian'
                GROUP BY 1
            )
            SELECT COUNT(*) AS distinct_geometries,
                   COUNT(*) FILTER (WHERE occurrences > 1) AS duplicate_geometry_groups,
                   COALESCE(SUM(occurrences - 1), 0) AS duplicate_geometry_edges,
                   COALESCE(SUM(metres), 0) AS distinct_geometry_metres
            FROM grouped
            SQL, $params);

        $coverage = array_fill_keys(self::WAY_ATTRIBUTES, ['tagged_edges' => 0, 'tagged_metres' => 0.0]);
        $parent = [];
        $size = [];
        $edgeCount = 0;
        $metres = 0.0;
        $stepEdges = 0;
        $root = static function (int $node) use (&$parent): int {
            while ($parent[$node] !== $node) {
                $parent[$node] = $parent[$parent[$node]];
                $node = $parent[$node];
            }

            return $node;
        };

        $rows = $this->connection->executeQuery(<<<'SQL'
            SELECT s.from_node, s.to_node, ST_Length(s.geom::geography) AS metres, w.highway, w.tags::text AS tags
            FROM geo_segment s JOIN geo_way w ON w.snapshot_id = s.snapshot_id AND w.osm_id = s.way_id
            WHERE s.snapshot_id = :id AND w.category = 'pedestrian'
            SQL, $params);

        foreach ($rows->iterateAssociative() as $row) {
            ++$edgeCount;
            $length = (float) $row['metres'];
            $metres += $length;
            $stepEdges += $row['highway'] === 'steps' ? 1 : 0;
            $tags = json_decode($row['tags'], true, flags: JSON_THROW_ON_ERROR);
            foreach (self::WAY_ATTRIBUTES as $attribute) {
                $tag = strtolower(trim($tags[$attribute] ?? ''));
                if (!in_array($tag, ['', 'unknown', 'unspecified'], true)) {
                    ++$coverage[$attribute]['tagged_edges'];
                    $coverage[$attribute]['tagged_metres'] += $length;
                }
            }

            $from = (int) $row['from_node'];
            $to = (int) $row['to_node'];
            foreach ([$from, $to] as $node) {
                if (!isset($parent[$node])) {
                    $parent[$node] = $node;
                    $size[$node] = 1;
                }
            }
            $a = $root($from);
            $b = $root($to);
            if ($a !== $b) {
                if ($size[$a] < $size[$b]) {
                    [$a, $b] = [$b, $a];
                }
                $parent[$b] = $a;
                $size[$a] += $size[$b];
                unset($size[$b]);
            }
        }

        foreach ($coverage as &$metric) {
            $metric['tagged_metres'] = round($metric['tagged_metres'], 3);
            $metric['edge_percent'] = $edgeCount > 0 ? round(100 * $metric['tagged_edges'] / $edgeCount, 2) : null;
        }
        unset($metric);

        $snapshot['id'] = (int) $snapshot['id'];
        $snapshot['importer_revision'] = (int) $snapshot['importer_revision'];
        $snapshot['skipped_outside_edges'] = (int) $snapshot['skipped_outside_edges'];
        $snapshot['skipped_zero_length_edges'] = (int) $snapshot['skipped_zero_length_edges'];
        foreach (['west', 'south', 'east', 'north'] as $coordinate) {
            $snapshot[$coordinate] = (float) $snapshot[$coordinate];
        }

        return [
            'snapshot' => $snapshot,
            'ways' => array_map('intval', $wayCounts),
            'nodes' => array_map('intval', $nodeCounts),
            'all_nodes' => $allNodes,
            'all_linear_edges' => $allLinearEdges,
            'pedestrian_candidates' => [
                'source_edges' => $edgeCount,
                'source_edge_metres' => round($metres, 3),
                'distinct_geometries' => (int) $geometry['distinct_geometries'],
                'distinct_geometry_metres' => round((float) $geometry['distinct_geometry_metres'], 3),
                'duplicate_geometry_groups' => (int) $geometry['duplicate_geometry_groups'],
                'duplicate_geometry_edges' => (int) $geometry['duplicate_geometry_edges'],
                'step_edges' => $stepEdges,
                'connected_components_by_node_id' => count($size),
                'largest_component_nodes' => $size === [] ? 0 : max($size),
                'candidate_endpoint_nodes' => count($parent),
                'tag_presence_by_source_edge' => $coverage,
            ],
            'limitations' => [
                'Mapped data only; no field inspection or accessibility assessment.',
                'Way counts include full selected ways. Node counts and edges are bounded; edges crossing the boundary are omitted.',
                'Candidate ways are not necessarily passable. Access restrictions and directional tags remain raw evidence.',
                'Identical reversed geometry is grouped only for length statistics, not merged into topology. Partial overlaps are not deduplicated.',
                'Components ignore direction and access constraints; connectivity uses shared OSM node IDs, not geometric intersections.',
                'Tag presence does not establish a measurement, freshness or compatibility. Source database timestamp is not an observation date.',
                'Road sidewalk tags are context only; no fabricated sidewalk centerlines.',
            ],
        ];
    }
}
