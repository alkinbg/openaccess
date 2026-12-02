<?php

declare(strict_types=1);

namespace App\Repository\Community;

use App\DTO\Community\ObservationInput;
use App\DTO\Community\ReportTarget;
use App\DTO\Community\SanitizedPhoto;
use Doctrine\DBAL\Connection;

final readonly class ObservationRepository
{
    private const string VIEW = <<<'SQL'
        SELECT o.id, o.author_id, o.snapshot_id, o.feature_id, o.attribute, o.value_int, o.value_code,
            o.observed_at, o.expires_at, o.submitted_at, o.supersedes_id, s.source_sha256,
            COALESCE(r.outcome, 'pending') AS status, r.reason AS review_reason, r.reviewed_at,
            CASE WHEN p.observation_id IS NOT NULL THEN 1 ELSE 0 END AS has_private_photo,
            p.width AS photo_width, p.height AS photo_height,
            CASE WHEN r.outcome = 'approved' AND r.photo_visibility = 'redacted'
                AND rp.observation_id IS NOT NULL THEN 1 ELSE 0 END AS has_public_photo,
            CASE
                WHEN r.outcome IS NULL THEN 'pending'
                WHEN r.outcome = 'rejected' THEN 'rejected'
                WHEN EXISTS (
                    SELECT 1 FROM community_observation child
                    JOIN community_review cr ON cr.observation_id = child.id AND cr.outcome = 'approved'
                    WHERE child.supersedes_id = o.id
                ) THEN 'superseded'
                WHEN o.expires_at <= CURRENT_TIMESTAMP THEN 'stale'
                WHEN EXISTS (
                    SELECT 1 FROM community_observation other
                    JOIN community_review ort ON ort.observation_id = other.id AND ort.outcome = 'approved'
                    WHERE other.snapshot_id = o.snapshot_id AND other.feature_id = o.feature_id
                        AND other.attribute = o.attribute AND other.id <> o.id
                        AND other.expires_at > CURRENT_TIMESTAMP
                        AND (other.value_int IS DISTINCT FROM o.value_int OR other.value_code IS DISTINCT FROM o.value_code)
                        AND NOT EXISTS (
                            SELECT 1 FROM community_observation replacement
                            JOIN community_review rr ON rr.observation_id = replacement.id AND rr.outcome = 'approved'
                            WHERE replacement.supersedes_id = other.id
                        )
                ) THEN 'conflict'
                ELSE 'current'
            END AS evidence_state
        FROM community_observation o
        JOIN geo_snapshot s ON s.id = o.snapshot_id
        LEFT JOIN community_review r ON r.observation_id = o.id
        LEFT JOIN community_photo p ON p.observation_id = o.id
        LEFT JOIN community_redacted_photo rp ON rp.observation_id = o.id
        SQL;

    public function __construct(private Connection $connection)
    {
    }

    public function find(string $id, bool $lock = false): ?array
    {
        $row = $this->connection->fetchAssociative(self::VIEW."\nWHERE o.id = :id".($lock ? ' FOR UPDATE OF o' : ''), ['id' => $id]);
        return $row === false ? null : $row;
    }

    /** @return list<array<string,mixed>> */
    public function own(int $author): array
    {
        return $this->connection->fetchAllAssociative(self::VIEW."\nWHERE o.author_id = :author ORDER BY o.submitted_at DESC, o.id LIMIT 50", ['author' => $author]);
    }

    /** @return list<array<string,mixed>> */
    public function pending(): array
    {
        return $this->connection->fetchAllAssociative(self::VIEW."\nWHERE r.observation_id IS NULL ORDER BY o.submitted_at, o.id LIMIT 50");
    }

    /** @return list<array<string,mixed>> */
    public function approved(?ReportTarget $target = null): array
    {
        $where = "r.outcome = 'approved'";
        $params = [];
        if ($target !== null) {
            $where .= ' AND o.snapshot_id = :snapshot AND o.feature_id = :feature';
            $params = ['snapshot' => $target->snapshotId, 'feature' => $target->featureId];
        }

        return $this->connection->fetchAllAssociative(self::VIEW."\nWHERE ".$where.' ORDER BY o.observed_at DESC, o.id LIMIT 50', $params);
    }

    public function lockActiveAccount(int $id, bool $moderator = false): bool
    {
        return $this->connection->fetchOne(
            'SELECT id FROM community_account WHERE id = :id AND disabled_at IS NULL'.($moderator ? ' AND is_moderator' : '').' FOR UPDATE',
            ['id' => $id],
        ) !== false;
    }

    public function findRequest(int $author, string $key): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, payload_sha256 FROM community_observation WHERE author_id = :author AND request_key = :key',
            ['author' => $author, 'key' => $key],
        );
        return $row === false ? null : $row;
    }

    public function hasPendingOrApprovedCorrection(string $id): bool
    {
        return (int) $this->connection->fetchOne(<<<'SQL'
            SELECT COUNT(*) FROM community_observation c
            LEFT JOIN community_review r ON r.observation_id = c.id
            WHERE c.supersedes_id = :id AND (r.outcome IS NULL OR r.outcome = 'approved')
            SQL, ['id' => $id]) > 0;
    }

    public function insert(string $id, int $author, ReportTarget $target, ObservationInput $input, string $fingerprint, ?SanitizedPhoto $photo): void
    {
        $this->connection->insert('community_observation', [
            'id' => $id,
            'author_id' => $author,
            'request_key' => $input->requestKey,
            'payload_sha256' => $fingerprint,
            'snapshot_id' => $target->snapshotId,
            'feature_id' => $target->featureId,
            'node_id' => $target->nodeId,
            'way_id' => $target->wayId,
            'segment_ordinal' => $target->ordinal,
            'attribute' => $input->attribute->value,
            'value_int' => $input->valueInt,
            'value_code' => $input->valueCode,
            'observed_at' => $input->observedAt->format(DATE_ATOM),
            'expires_at' => $input->expiresAt->format(DATE_ATOM),
            'supersedes_id' => $input->supersedesId,
        ]);

        if ($photo !== null) {
            $this->connection->executeStatement(
                "INSERT INTO community_photo (observation_id, content, sha256, width, height) VALUES (:id, decode(:bytes, 'base64'), :sha, :width, :height)",
                ['id' => $id, 'bytes' => base64_encode($photo->content), 'sha' => $photo->sha256, 'width' => $photo->width, 'height' => $photo->height],
            );
        }
    }

    public function privatePhoto(string $id): ?SanitizedPhoto
    {
        $row = $this->connection->fetchAssociative(
            "SELECT encode(content, 'base64') AS bytes, sha256, width, height FROM community_photo WHERE observation_id = :id",
            ['id' => $id],
        );
        if ($row === false) {
            return null;
        }
        $bytes = base64_decode($row['bytes'], true);
        if ($bytes === false || !hash_equals($row['sha256'], hash('sha256', $bytes))) {
            throw new \RuntimeException('Stored private photo failed its integrity check.');
        }
        return new SanitizedPhoto($bytes, (int) $row['width'], (int) $row['height']);
    }

    public function publicPhoto(string $id): ?string
    {
        $row = $this->connection->fetchAssociative(<<<'SQL'
            SELECT encode(p.content, 'base64') AS bytes, p.sha256
            FROM community_redacted_photo p
            JOIN community_review r ON r.observation_id = p.observation_id
            WHERE p.observation_id = :id AND r.outcome = 'approved' AND r.photo_visibility = 'redacted'
            SQL, ['id' => $id]);
        if ($row === false) {
            return null;
        }
        $bytes = base64_decode($row['bytes'], true);
        if ($bytes === false || !hash_equals($row['sha256'], hash('sha256', $bytes))) {
            throw new \RuntimeException('Stored redacted photo failed its integrity check.');
        }
        return $bytes;
    }

    public function insertReview(string $id, int $reviewer, string $outcome, string $reason, ?SanitizedPhoto $derivative, array $masks): void
    {
        $this->connection->insert('community_review', [
            'observation_id' => $id,
            'reviewer_id' => $reviewer,
            'outcome' => $outcome,
            'reason' => $reason,
            'photo_visibility' => $derivative === null ? 'withheld' : 'redacted',
        ]);
        if ($derivative !== null) {
            $this->connection->executeStatement(
                "INSERT INTO community_redacted_photo (observation_id, content, sha256, masks) VALUES (:id, decode(:bytes, 'base64'), :sha, CAST(:masks AS jsonb))",
                ['id' => $id, 'bytes' => base64_encode($derivative->content), 'sha' => $derivative->sha256, 'masks' => json_encode($masks, JSON_THROW_ON_ERROR)],
            );
        }
    }
}
