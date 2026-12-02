<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Independent community observations, review decisions and quarantined media';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE community_account (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                handle VARCHAR(40) NOT NULL UNIQUE CHECK (handle ~ '^[a-z][a-z0-9_-]{2,39}$'),
                password_hash VARCHAR(255) NOT NULL,
                is_moderator BOOLEAN NOT NULL DEFAULT FALSE,
                created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                disabled_at TIMESTAMPTZ
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE community_observation (
                id CHAR(32) PRIMARY KEY CHECK (id ~ '^[a-f0-9]{32}$'),
                author_id BIGINT NOT NULL REFERENCES community_account(id),
                request_key CHAR(32) NOT NULL CHECK (request_key ~ '^[a-f0-9]{32}$'),
                payload_sha256 CHAR(64) NOT NULL CHECK (payload_sha256 ~ '^[a-f0-9]{64}$'),
                snapshot_id BIGINT NOT NULL REFERENCES geo_snapshot(id),
                feature_id VARCHAR(64) NOT NULL,
                node_id BIGINT,
                way_id BIGINT,
                segment_ordinal INTEGER,
                attribute VARCHAR(24) NOT NULL,
                value_int INTEGER,
                value_code VARCHAR(24),
                observed_at TIMESTAMPTZ NOT NULL,
                expires_at TIMESTAMPTZ NOT NULL,
                submitted_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                supersedes_id CHAR(32) REFERENCES community_observation(id),
                UNIQUE (author_id, request_key),
                FOREIGN KEY (snapshot_id, node_id) REFERENCES geo_node(snapshot_id, osm_id),
                FOREIGN KEY (snapshot_id, way_id, segment_ordinal) REFERENCES geo_segment(snapshot_id, way_id, ordinal),
                CHECK (
                    (node_id IS NOT NULL AND way_id IS NULL AND segment_ordinal IS NULL
                     AND feature_id = 'n' || node_id::text)
                    OR
                    (node_id IS NULL AND way_id IS NOT NULL AND segment_ordinal IS NOT NULL
                     AND feature_id = 'w' || way_id::text || '-' || segment_ordinal::text)
                ),
                CHECK (expires_at > observed_at AND observed_at <= submitted_at),
                CHECK (supersedes_id IS NULL OR supersedes_id <> id),
                CHECK (
                    (attribute = 'width' AND value_int IS NOT NULL AND value_int BETWEEN 1 AND 100000 AND value_code IS NULL AND way_id IS NOT NULL)
                    OR (attribute = 'kerb-height' AND value_int IS NOT NULL AND value_int BETWEEN 0 AND 1000 AND value_code IS NULL AND node_id IS NOT NULL)
                    OR (attribute = 'incline' AND value_int IS NOT NULL AND value_int BETWEEN -1000 AND 1000 AND value_code IS NULL AND way_id IS NOT NULL)
                    OR (attribute = 'steps' AND value_int IS NOT NULL AND value_int BETWEEN 0 AND 1000 AND value_code IS NULL AND way_id IS NOT NULL)
                    OR (attribute = 'surface' AND value_int IS NULL AND value_code IS NOT NULL AND value_code IN ('paved','gravel','ground','other') AND way_id IS NOT NULL)
                    OR (attribute IN ('ramp','obstruction') AND value_int IS NULL AND value_code IS NOT NULL AND value_code IN ('present','absent'))
                )
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE community_photo (
                observation_id CHAR(32) PRIMARY KEY REFERENCES community_observation(id),
                content BYTEA NOT NULL CHECK (octet_length(content) BETWEEN 1 AND 2097152),
                sha256 CHAR(64) NOT NULL CHECK (sha256 ~ '^[a-f0-9]{64}$'),
                width INTEGER NOT NULL CHECK (width BETWEEN 1 AND 1600),
                height INTEGER NOT NULL CHECK (height BETWEEN 1 AND 1600)
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE community_review (
                observation_id CHAR(32) PRIMARY KEY REFERENCES community_observation(id),
                reviewer_id BIGINT NOT NULL REFERENCES community_account(id),
                outcome VARCHAR(12) NOT NULL CHECK (outcome IN ('approved','rejected')),
                reason VARCHAR(24) NOT NULL,
                reviewed_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                photo_visibility VARCHAR(12) NOT NULL CHECK (photo_visibility IN ('withheld','redacted')),
                CHECK (
                    (outcome = 'approved' AND reason = 'reviewed')
                    OR (outcome = 'rejected' AND reason IN ('insufficient','privacy','duplicate','invalid') AND photo_visibility = 'withheld')
                )
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE community_redacted_photo (
                observation_id CHAR(32) PRIMARY KEY REFERENCES community_review(observation_id),
                content BYTEA NOT NULL CHECK (octet_length(content) BETWEEN 1 AND 2097152),
                sha256 CHAR(64) NOT NULL CHECK (sha256 ~ '^[a-f0-9]{64}$'),
                masks JSONB NOT NULL CHECK (jsonb_typeof(masks) = 'array')
            )
            SQL);
        $this->addSql('CREATE INDEX community_observation_target_idx ON community_observation (snapshot_id, feature_id, attribute, observed_at DESC)');
        $this->addSql('CREATE INDEX community_observation_author_idx ON community_observation (author_id, submitted_at DESC)');
        $this->addSql('CREATE INDEX community_observation_supersedes_idx ON community_observation (supersedes_id)');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Community evidence and review history must not be discarded by an automatic rollback.');
    }
}
