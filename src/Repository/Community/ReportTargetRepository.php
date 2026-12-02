<?php

declare(strict_types=1);

namespace App\Repository\Community;

use App\DTO\Community\ReportTarget;
use App\Repository\Mapping\PilotMapRepository;
use Doctrine\DBAL\Connection;

final readonly class ReportTargetRepository
{
    public function __construct(private Connection $connection, private PilotMapRepository $map)
    {
    }

    public function find(string $feature): ?ReportTarget
    {
        if (!preg_match('/\A'.ReportTarget::PATTERN.'\z/D', $feature)) {
            return null;
        }
        $snapshot = $this->map->findArchivedSnapshot();
        if ($snapshot === null) {
            return null;
        }
        $snapshotId = (int) $snapshot['id'];
        if ($feature[0] === 'n') {
            $id = substr($feature, 1);
            $row = $this->connection->fetchAssociative(<<<'SQL'
                SELECT ST_AsGeoJSON(n.geom, 9, 0) AS geometry
                FROM geo_node n JOIN geo_snapshot s ON s.id = n.snapshot_id
                WHERE n.snapshot_id = :snapshot AND n.osm_id::text = :id
                    AND ST_Intersects(n.geom, s.bounds)
                    AND (n.tags->>'highway' = 'crossing' OR jsonb_exists(n.tags, 'kerb')
                        OR jsonb_exists(n.tags, 'kerb:height') OR jsonb_exists(n.tags, 'barrier')
                        OR jsonb_exists(n.tags, 'wheelchair'))
                SQL, ['snapshot' => $snapshotId, 'id' => $id]);
            return $row === false ? null : new ReportTarget($snapshotId, $feature, 'point', $id, null, null, json_decode($row['geometry'], true, flags: JSON_THROW_ON_ERROR));
        }

        [$wayId, $ordinal] = explode('-', substr($feature, 1), 2);
        // Keep oversized numeric IDs as strings; do not cast untrusted text to BIGINT.
        $row = $this->connection->fetchAssociative(<<<'SQL'
            SELECT ST_AsGeoJSON(s.geom, 9, 0) AS geometry
            FROM geo_segment s
            JOIN geo_way w ON w.snapshot_id = s.snapshot_id AND w.osm_id = s.way_id
            WHERE s.snapshot_id = :snapshot AND s.way_id::text = :way
                AND s.ordinal = :ordinal AND w.category = 'pedestrian'
            SQL, ['snapshot' => $snapshotId, 'way' => $wayId, 'ordinal' => (int) $ordinal]);

        return $row === false || $feature !== 'w'.$wayId.'-'.(int) $ordinal ? null
            : new ReportTarget($snapshotId, $feature, 'pedestrian', null, $wayId, (int) $ordinal, json_decode($row['geometry'], true, flags: JSON_THROW_ON_ERROR));
    }
}
