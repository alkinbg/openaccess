<?php

declare(strict_types=1);

namespace App\Service\Routing;

use App\DTO\Routing\ObservationIndex;
use App\DTO\Routing\RoutingGraph;
use App\DTO\Routing\Traversal;
use App\Repository\Routing\PilotRoutingRepository;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

final readonly class PilotGraphBuilder
{
    public function __construct(private PilotRoutingRepository $repository, private ArchivedConstraintReader $reader)
    {
    }

    public function build(DateTimeImmutable $asOf): RoutingGraph
    {
        $asOf = $asOf->setTimezone(new DateTimeZone('UTC'));
        $data = $this->repository->read($asOf);
        $index = new ObservationIndex($data['observations'], $asOf);
        $nodes = [];
        $arcs = [];
        foreach ($data['segments'] as $segment) {
            $metres = (float) $segment['metres'];
            if (!is_finite($metres) || $metres <= 0 || $metres > 100000) {
                throw new RuntimeException('Invalid geographic segment distance.');
            }
            $distance = max(1, (int) round($metres * 1000));
            $tags = json_decode($segment['tags'], true, flags: JSON_THROW_ON_ERROR);
            $a = $segment['from_id'];
            $b = $segment['to_id'];
            $aTags = json_decode($segment['from_tags'], true, flags: JSON_THROW_ON_ERROR);
            $bTags = json_decode($segment['to_tags'], true, flags: JSON_THROW_ON_ERROR);
            $nodes[$a] = $nodes[$b] = true;
            foreach ([false, true] as $reverse) {
                $from = $reverse ? $b : $a;
                $to = $reverse ? $a : $b;
                $fromTags = $reverse ? $bTags : $aTags;
                $toTags = $reverse ? $aTags : $bTags;
                $checks = [];
                foreach (Traversal::CHECKS as $key => $constraint) {
                    [$target, $sourceTags] = match (true) {
                        str_starts_with($key, 'from_') => [$from, $fromTags],
                        str_starts_with($key, 'to_') => [$to, $toTags],
                        default => [$segment['feature_id'], $tags],
                    };
                    $raw = $this->reader->read($constraint, $sourceTags, $reverse);
                    $checks[$key] = $index->resolve($constraint, $target, $raw['value'], $raw['review'], $reverse);
                }
                $arcs[] = new Traversal(
                    $segment['feature_id'].($reverse ? ':reverse' : ':forward'),
                    $segment['feature_id'], $from, $to, $distance, $checks,
                );
            }
        }

        $provenance = $data['snapshot'] + [
            'policy_revision' => TraversalPolicy::REVISION,
            'as_of' => $asOf->format('Y-m-d\TH:i:s.u\Z'),
            'source_segments' => count($data['segments']),
            'community_records' => count($data['observations']),
        ];

        return new RoutingGraph(
            array_keys($nodes), $arcs, 'osm-archive',
            hash('sha256', json_encode([$provenance, $data['segments'], $data['observations']], JSON_THROW_ON_ERROR)),
            $provenance,
        );
    }
}
