<?php

declare(strict_types=1);

namespace App\Repository\Routing;

use App\DTO\Routing\RoutingGraph;
use App\Repository\Mapping\PilotMapRepository;
use App\Service\Community\CommunityMode;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use OverflowException;
use RuntimeException;

final readonly class PilotRoutingRepository
{
    private const int MAX_OBSERVATIONS = 20000;

    public function __construct(
        private Connection $connection,
        private PilotMapRepository $map,
        private CommunityMode $community,
    ) {
    }

    /** @return array{snapshot: array, segments: list<array>, observations: list<array>} */
    public function read(DateTimeImmutable $asOf, bool $includeCommunity = true): array
    {
        $snapshot = $this->map->findArchivedSnapshot() ?? throw new RuntimeException('Archived pilot snapshot is unavailable.');
        if (new DateTimeImmutable($snapshot['source_base_at']) > $asOf) {
            throw new \InvalidArgumentException('The experiment time precedes the archived source.');
        }
        $params = ['snapshot' => (int) $snapshot['id']];
        $segments = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT 'w' || s.way_id::text || '-' || s.ordinal::text AS feature_id,
                   'n' || s.from_node::text AS from_id, 'n' || s.to_node::text AS to_id,
                   ST_Length(s.geom::geography) AS metres,
                   w.tags::text AS tags, a.tags::text AS from_tags, b.tags::text AS to_tags
            FROM geo_segment s
            JOIN geo_way w ON w.snapshot_id = s.snapshot_id AND w.osm_id = s.way_id
            JOIN geo_node a ON a.snapshot_id = s.snapshot_id AND a.osm_id = s.from_node
            JOIN geo_node b ON b.snapshot_id = s.snapshot_id AND b.osm_id = s.to_node
            WHERE s.snapshot_id = :snapshot AND w.category = 'pedestrian'
            ORDER BY s.way_id, s.ordinal
            LIMIT 4001
            SQL, $params);
        if ($segments === [] || count($segments) * 2 > RoutingGraph::MAX_ARCS) {
            throw new RuntimeException('Pilot graph is empty or exceeds its bound.');
        }

        $observations = [];
        if ($includeCommunity && $this->community->isEnabled()) {
            // One statement captures all eligible evidence as of a single
            // reference instant. Never use the community UI's 50-item limit.
            // No contributor identifiers, photos, or account information.
            $observations = $this->connection->fetchAllAssociative(<<<'SQL'
                SELECT o.id, o.feature_id, o.attribute, o.value_int, o.value_code,
                       o.observed_at, o.expires_at, r.reviewed_at
                FROM community_observation o
                JOIN community_review r ON r.observation_id = o.id AND r.outcome = 'approved'
                WHERE o.snapshot_id = :snapshot AND o.observed_at <= :as_of AND r.reviewed_at <= :as_of
                    AND NOT EXISTS (
                        SELECT 1 FROM community_observation child
                        JOIN community_review cr ON cr.observation_id = child.id AND cr.outcome = 'approved'
                        WHERE child.supersedes_id = o.id AND cr.reviewed_at <= :as_of
                    )
                ORDER BY o.feature_id, o.attribute, o.id
                LIMIT 20001
                SQL, $params + ['as_of' => $asOf->format('Y-m-d\TH:i:s.uP')]);
            if (count($observations) > self::MAX_OBSERVATIONS) {
                throw new OverflowException('Routing evidence exceeds the experiment bound; no partial evaluation.');
            }
        }

        unset($snapshot['id']);
        return ['snapshot' => $snapshot, 'segments' => $segments, 'observations' => $observations];
    }
}
