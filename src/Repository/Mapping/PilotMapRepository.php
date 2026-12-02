<?php

declare(strict_types=1);

namespace App\Repository\Mapping;

use App\DTO\Mapping\PilotMapQuery;
use App\Service\Mapping\PilotArea;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class PilotMapRepository
{
    // Do not automatically activate a newer, unreviewed import or a synthetic fixture.
    public const int MAX_FEATURES = 4000;

    public function __construct(
        private Connection $connection,
        #[Autowire('%kernel.project_dir%')] private string $projectDir,
    ) {
    }

    /** @return array<string, mixed>|null */
    public function findArchivedSnapshot(): ?array
    {
        $manifest = json_decode((string) file_get_contents($this->projectDir.'/research/data/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        $row = $this->connection->fetchAssociative(<<<'SQL'
            SELECT id, source_sha256, query_sha256, source_license, attribution,
                   to_char(source_base_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') AS source_base_at
            FROM geo_snapshot
            WHERE area_key = :area AND source_kind = 'osm'
                AND source_sha256 = :sha AND query_sha256 = :spec
                AND importer_revision = 1 AND source_license = 'ODbL-1.0'
                AND source_base_at = :source_date
            SQL, [
                'area' => PilotArea::KEY,
                'sha' => $manifest['snapshot_sha256'],
                'spec' => $manifest['extraction_spec_sha256'],
                'source_date' => $manifest['source_base_at'],
            ]);

        return $row === false ? null : $row;
    }

    /** @return list<array<string, mixed>> */
    public function findFeatures(int $snapshotId, PilotMapQuery $query): array
    {
        [$west, $south, $east, $north] = $query->bounds;

        return $this->connection->fetchAllAssociative(<<<'SQL'
            WITH viewport AS (
                SELECT ST_MakeEnvelope(:west, :south, :east, :north, 4326) AS geom
            ), features AS (
                SELECT 'w' || s.way_id::text || '-' || s.ordinal::text AS feature_id,
                       'way' AS osm_type, s.way_id::text AS osm_id,
                       w.category, w.tags::text AS tags,
                       ST_AsGeoJSON(s.geom, 9, 0) AS geometry,
                       ST_Length(s.geom::geography) AS length_metres
                FROM geo_segment s
                JOIN geo_way w ON w.snapshot_id = s.snapshot_id AND w.osm_id = s.way_id
                CROSS JOIN viewport v
                WHERE s.snapshot_id = :snapshot
                    AND ST_Intersects(s.geom, v.geom)
                UNION ALL
                SELECT 'n' || n.osm_id::text AS feature_id,
                       'node' AS osm_type, n.osm_id::text AS osm_id,
                       'point' AS category, n.tags::text AS tags,
                       ST_AsGeoJSON(n.geom, 9, 0) AS geometry,
                       NULL::double precision AS length_metres
                FROM geo_node n CROSS JOIN viewport v
                WHERE n.snapshot_id = :snapshot
                    AND ST_Intersects(n.geom, v.geom)
                    AND (n.tags->>'highway' = 'crossing'
                        OR jsonb_exists(n.tags, 'kerb')
                        OR jsonb_exists(n.tags, 'kerb:height')
                        OR jsonb_exists(n.tags, 'barrier')
                        OR jsonb_exists(n.tags, 'wheelchair'))
            )
            SELECT * FROM features
            ORDER BY feature_id
            LIMIT 4001
            SQL, ['snapshot' => $snapshotId, 'west' => $west, 'south' => $south, 'east' => $east, 'north' => $north]);
    }
}
