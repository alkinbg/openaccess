<?php

declare(strict_types=1);

namespace App\Service\Mapping;

use App\DTO\Mapping\PilotMapQuery;
use App\Repository\Mapping\PilotMapRepository;
use DateTimeImmutable;
use OverflowException;

final readonly class PilotMapService
{
    public function __construct(
        private PilotMapRepository $repository,
        private MapEvidenceClassifier $classifier,
    ) {
    }

    /** @return array<string, mixed>|null */
    public function read(PilotMapQuery $query): ?array
    {
        $snapshot = $this->repository->findArchivedSnapshot();
        if ($snapshot === null) {
            return null;
        }
        $rows = $this->repository->findFeatures((int) $snapshot['id'], $query);
        if (count($rows) > PilotMapRepository::MAX_FEATURES) {
            throw new OverflowException('The pilot map feature limit was exceeded.');
        }

        $features = [];
        $counts = ['pedestrian' => 0, 'road_context' => 0, 'point' => 0];
        $states = ['unknown' => 0, 'reported' => 0, 'review' => 0, 'context' => 0];
        foreach ($rows as $row) {
            $tags = json_decode($row['tags'], true, flags: JSON_THROW_ON_ERROR);
            $evidence = $this->classifier->classify($row['category'], $tags, $query->profile);
            ++$counts[$row['category']];
            ++$states[$evidence['state']];
            $features[] = [
                'type' => 'Feature',
                'id' => $row['feature_id'],
                'geometry' => json_decode($row['geometry'], true, flags: JSON_THROW_ON_ERROR),
                'properties' => [
                    'category' => $row['category'],
                    'osm_type' => $row['osm_type'],
                    'osm_id' => $row['osm_id'],
                    'length_metres' => $row['length_metres'] === null ? null : round((float) $row['length_metres'], 2),
                    'tags' => (object) $tags,
                ] + $evidence,
            ];
        }

        $sourceDate = new DateTimeImmutable($snapshot['source_base_at']);
        $olderSnapshot = $sourceDate <= new DateTimeImmutable('-90 days');

        return [
            'type' => 'FeatureCollection',
            'bbox' => $query->bounds,
            'features' => $features,
            'metadata' => [
                'area_key' => PilotArea::KEY,
                'source_sha256' => $snapshot['source_sha256'],
                'extraction_spec_sha256' => $snapshot['query_sha256'],
                'source_base_at' => $snapshot['source_base_at'],
                'source_license' => $snapshot['source_license'],
                'attribution' => $snapshot['attribution'],
                'profile' => $query->profile,
                'counts' => $counts,
                'states' => $states,
                'source_snapshot_older_than_90_days' => $olderSnapshot,
                'observation_dates_known' => false,
                'field_verified' => false,
                'routing_available' => false,
            ],
        ];
    }
}
