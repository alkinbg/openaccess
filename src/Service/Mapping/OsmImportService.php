<?php

declare(strict_types=1);

namespace App\Service\Mapping;

use App\DTO\Mapping\OsmSnapshot;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use RuntimeException;

final readonly class OsmImportService
{
    private const int REVISION = 1;

    public function __construct(private Connection $connection, private PilotArea $pilot)
    {
    }

    public function import(OsmSnapshot $snapshot, string $queryHash): int
    {
        if (!preg_match('/\A[0-9a-f]{64}\z/', $queryHash)) {
            throw new InvalidArgumentException('Invalid query hash.');
        }

        return $this->connection->transactional(function (Connection $db) use ($snapshot, $queryHash): int {
            $kind = $snapshot->fixture ? 'fixture' : 'osm';
            $identity = [
                'area' => PilotArea::KEY,
                'kind' => $kind,
                'sha' => $snapshot->sha256,
                'query' => $queryHash,
                'revision' => self::REVISION,
            ];

            $id = $db->fetchOne(<<<'SQL'
                INSERT INTO geo_snapshot
                    (area_key, source_kind, source_sha256, query_sha256, importer_revision, source_base_at, source_license, attribution, bounds)
                VALUES
                    (:area, :kind, :sha, :query, :revision, :base, :license, :attribution,
                     ST_MakeEnvelope(:west, :south, :east, :north, 4326))
                ON CONFLICT (area_key, source_kind, source_sha256, query_sha256, importer_revision) DO NOTHING
                RETURNING id
                SQL, $identity + [
                    'base' => $snapshot->sourceBaseAt,
                    'license' => $snapshot->fixture ? 'synthetic' : 'ODbL-1.0',
                    'attribution' => $snapshot->fixture ? 'Synthetic OpenAccess fixture' : '© OpenStreetMap contributors — https://www.openstreetmap.org/copyright',
                    'west' => PilotArea::WEST,
                    'south' => PilotArea::SOUTH,
                    'east' => PilotArea::EAST,
                    'north' => PilotArea::NORTH,
                ]);

            if ($id === false) {
                $existing = $db->fetchOne(<<<'SQL'
                    SELECT id FROM geo_snapshot
                    WHERE area_key = :area AND source_kind = :kind AND source_sha256 = :sha
                        AND query_sha256 = :query AND importer_revision = :revision
                    SQL, $identity);
                if ($existing === false) {
                    throw new RuntimeException('Existing import identity could not be resolved.');
                }

                return (int) $existing;
            }

            $snapshotId = (int) $id;
            $inside = [];
            foreach ($snapshot->nodes as $nodeId => $node) {
                $inside[$nodeId] = $this->pilot->contains($node['lat'], $node['lon']);
                $db->executeStatement(<<<'SQL'
                    INSERT INTO geo_node (snapshot_id, osm_id, tags, geom)
                    VALUES (:snapshot, :id, CAST(:tags AS jsonb), ST_SetSRID(ST_MakePoint(:lon, :lat), 4326))
                    SQL, [
                        'snapshot' => $snapshotId,
                        'id' => $nodeId,
                        'tags' => json_encode((object) $node['tags'], JSON_THROW_ON_ERROR),
                        'lon' => $node['lon'],
                        'lat' => $node['lat'],
                    ]);
            }

            $outside = 0;
            $zeroLength = 0;
            $edgeCount = 0;
            foreach ($snapshot->ways as $wayId => $way) {
                $tags = $way['tags'];
                $category = $this->category($tags);
                $db->executeStatement(<<<'SQL'
                    INSERT INTO geo_way (snapshot_id, osm_id, category, highway, tags, node_ids)
                    VALUES (:snapshot, :id, :category, :highway, CAST(:tags AS jsonb), CAST(:nodes AS jsonb))
                    SQL, [
                        'snapshot' => $snapshotId,
                        'id' => $wayId,
                        'category' => $category,
                        'highway' => $tags['highway'],
                        'tags' => json_encode((object) $tags, JSON_THROW_ON_ERROR),
                        'nodes' => json_encode($way['nodes'], JSON_THROW_ON_ERROR),
                    ]);

                if ($category === 'area') {
                    continue;
                }

                $ids = $way['nodes'];
                for ($i = 0, $limit = count($ids) - 1; $i < $limit; ++$i) {
                    $from = $ids[$i];
                    $to = $ids[$i + 1];
                    if (!$inside[$from] || !$inside[$to]) {
                        ++$outside;
                        continue;
                    }
                    $a = $snapshot->nodes[$from];
                    $b = $snapshot->nodes[$to];
                    if ($from === $to || ($a['lat'] === $b['lat'] && $a['lon'] === $b['lon'])) {
                        ++$zeroLength;
                        continue;
                    }
                    $db->executeStatement(<<<'SQL'
                        INSERT INTO geo_segment (snapshot_id, way_id, ordinal, from_node, to_node, geom)
                        SELECT a.snapshot_id, :way, :ordinal, a.osm_id, b.osm_id, ST_MakeLine(a.geom, b.geom)
                        FROM geo_node a JOIN geo_node b ON b.snapshot_id = a.snapshot_id
                        WHERE a.snapshot_id = :snapshot AND a.osm_id = :from_id AND b.osm_id = :to_id
                        SQL, [
                            'snapshot' => $snapshotId,
                            'way' => $wayId,
                            'ordinal' => $i,
                            'from_id' => $from,
                            'to_id' => $to,
                        ]);
                    ++$edgeCount;
                }
            }

            if ($edgeCount === 0) {
                throw new InvalidArgumentException('No linear segments inside the configured pilot boundary.');
            }

            $db->executeStatement(<<<'SQL'
                UPDATE geo_snapshot SET skipped_outside_edges = :outside, skipped_zero_length_edges = :zero
                WHERE id = :id
                SQL, ['outside' => $outside, 'zero' => $zeroLength, 'id' => $snapshotId]);

            return $snapshotId;
        });
    }

    /** @param array<string, string> $tags */
    private function category(array $tags): string
    {
        if (($tags['area'] ?? null) === 'yes') {
            return 'area';
        }

        return in_array($tags['highway'], ['footway', 'pedestrian', 'path', 'steps'], true)
            ? 'pedestrian'
            : 'road_context';
    }
}
