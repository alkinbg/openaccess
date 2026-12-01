<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Versioned, source-specific pedestrian infrastructure snapshots in PostGIS';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE geo_snapshot (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                area_key VARCHAR(80) NOT NULL,
                source_kind VARCHAR(12) NOT NULL CHECK (source_kind IN ('osm', 'fixture')),
                source_sha256 CHAR(64) NOT NULL,
                query_sha256 CHAR(64) NOT NULL,
                importer_revision SMALLINT NOT NULL CHECK (importer_revision > 0),
                source_base_at TIMESTAMP WITH TIME ZONE NOT NULL,
                imported_at TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
                source_license VARCHAR(40) NOT NULL,
                attribution TEXT NOT NULL,
                bounds GEOMETRY(Polygon, 4326) NOT NULL,
                skipped_outside_edges INTEGER NOT NULL DEFAULT 0 CHECK (skipped_outside_edges >= 0),
                skipped_zero_length_edges INTEGER NOT NULL DEFAULT 0 CHECK (skipped_zero_length_edges >= 0),
                UNIQUE (area_key, source_kind, source_sha256, query_sha256, importer_revision)
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE geo_node (
                snapshot_id BIGINT NOT NULL REFERENCES geo_snapshot(id),
                osm_id BIGINT NOT NULL CHECK (osm_id > 0),
                tags JSONB NOT NULL CHECK (jsonb_typeof(tags) = 'object'),
                geom GEOMETRY(Point, 4326) NOT NULL,
                PRIMARY KEY (snapshot_id, osm_id)
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE geo_way (
                snapshot_id BIGINT NOT NULL REFERENCES geo_snapshot(id),
                osm_id BIGINT NOT NULL CHECK (osm_id > 0),
                category VARCHAR(20) NOT NULL CHECK (category IN ('pedestrian', 'road_context', 'area')),
                highway VARCHAR(255) NOT NULL,
                tags JSONB NOT NULL CHECK (jsonb_typeof(tags) = 'object'),
                node_ids JSONB NOT NULL CHECK (jsonb_typeof(node_ids) = 'array'),
                PRIMARY KEY (snapshot_id, osm_id)
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE geo_segment (
                snapshot_id BIGINT NOT NULL,
                way_id BIGINT NOT NULL,
                ordinal INTEGER NOT NULL CHECK (ordinal >= 0),
                from_node BIGINT NOT NULL,
                to_node BIGINT NOT NULL CHECK (from_node <> to_node),
                geom GEOMETRY(LineString, 4326) NOT NULL,
                PRIMARY KEY (snapshot_id, way_id, ordinal),
                FOREIGN KEY (snapshot_id, way_id) REFERENCES geo_way(snapshot_id, osm_id),
                FOREIGN KEY (snapshot_id, from_node) REFERENCES geo_node(snapshot_id, osm_id),
                FOREIGN KEY (snapshot_id, to_node) REFERENCES geo_node(snapshot_id, osm_id),
                CHECK (ST_NPoints(geom) = 2 AND NOT ST_IsEmpty(geom) AND ST_Length(geom) > 0)
            )
            SQL);
        $this->addSql('CREATE INDEX geo_node_geom_idx ON geo_node USING GIST (geom)');
        $this->addSql('CREATE INDEX geo_segment_geom_idx ON geo_segment USING GIST (geom)');
        $this->addSql('CREATE INDEX geo_segment_from_idx ON geo_segment (snapshot_id, from_node)');
        $this->addSql('CREATE INDEX geo_segment_to_idx ON geo_segment (snapshot_id, to_node)');
        $this->addSql('CREATE INDEX geo_way_category_idx ON geo_way (snapshot_id, category)');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Geographic snapshots contain evidence. Back up and use an explicitly reviewed recovery migration.');
    }
}
