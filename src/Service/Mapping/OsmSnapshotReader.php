<?php

declare(strict_types=1);

namespace App\Service\Mapping;

use App\DTO\Mapping\OsmSnapshot;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use JsonException;

final class OsmSnapshotReader
{
    private const int MAX_BYTES = 8_388_608;
    private const int MAX_ELEMENTS = 50_000;
    private const int MAX_REFERENCES = 200_000;
    private const array TAGS = [
        'highway', 'footway', 'sidewalk', 'sidewalk:left', 'sidewalk:right', 'sidewalk:both',
        'surface', 'smoothness', 'width', 'incline', 'kerb', 'kerb:height', 'wheelchair',
        'access', 'access:conditional', 'foot', 'foot:conditional', 'oneway', 'oneway:foot',
        'ramp', 'ramp:wheelchair', 'step_count', 'tactile_paving', 'barrier', 'crossing',
        'crossing:markings', 'area', 'bridge', 'tunnel', 'layer', 'level', 'lit',
    ];

    public function read(string $path, bool $fixture = false): OsmSnapshot
    {
        $file = realpath($path);
        if ($file === false || !is_file($file) || !is_readable($file)) {
            throw new InvalidArgumentException('A readable local snapshot file is required.');
        }

        $raw = file_get_contents($file, false, null, 0, self::MAX_BYTES + 1);
        if ($raw === false || strlen($raw) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Snapshot exceeds the 8 MiB pilot limit or cannot be read.');
        }

        return $this->decode($raw, $fixture);
    }

    public function decode(string $raw, bool $fixture = false): OsmSnapshot
    {
        if (strlen($raw) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Snapshot exceeds the 8 MiB pilot limit.');
        }

        try {
            $data = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Invalid snapshot JSON.', previous: $exception);
        }

        if (!is_array($data) || isset($data['remark']) || !is_array($data['osm3s'] ?? null)) {
            throw new InvalidArgumentException('Expected a complete OSM snapshot without an error remark.');
        }

        $metadata = $data['osm3s'];
        $copyright = $metadata['copyright'] ?? null;
        if (!is_string($copyright) || ($fixture
            ? $copyright !== 'Synthetic OpenAccess fixture'
            : (!str_contains($copyright, 'openstreetmap.org') || !str_contains($copyright, 'ODbL')))) {
            throw new InvalidArgumentException('Source attribution does not match the selected source kind.');
        }

        $method = $metadata['source_method'] ?? ($fixture ? 'fixture' : 'overpass');
        if (!is_string($method) || !in_array($method, $fixture ? ['fixture'] : ['overpass', 'geofabrik-pbf'], true)) {
            throw new InvalidArgumentException('Unsupported snapshot source method.');
        }

        $timestamp = $metadata['timestamp_osm_base'] ?? null;
        $date = is_string($timestamp)
            ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $timestamp, new DateTimeZone('UTC'))
            : false;
        if ($date === false || $date->format('Y-m-d\TH:i:s\Z') !== $timestamp) {
            throw new InvalidArgumentException('A valid UTC source database timestamp is required.');
        }

        $elements = $data['elements'] ?? null;
        if (!is_array($elements) || !array_is_list($elements) || count($elements) > self::MAX_ELEMENTS) {
            throw new InvalidArgumentException('Invalid or oversized elements list.');
        }

        $nodes = [];
        $ways = [];
        $references = 0;
        foreach ($elements as $element) {
            if (!is_array($element)) {
                throw new InvalidArgumentException('Invalid OSM element.');
            }

            $id = $element['id'] ?? null;
            if (!is_int($id) || $id <= 0) {
                throw new InvalidArgumentException('Invalid OSM identifier.');
            }

            $tags = $this->filterTags($element['tags'] ?? []);
            switch ($element['type'] ?? null) {
                case 'node':
                    if (isset($nodes[$id])) {
                        throw new InvalidArgumentException('Duplicate OSM node identifier.');
                    }
                    $nodes[$id] = [
                        'lat' => $this->coordinate($element['lat'] ?? null, 90),
                        'lon' => $this->coordinate($element['lon'] ?? null, 180),
                        'tags' => $tags,
                    ];
                    break;
                case 'way':
                    if (isset($ways[$id])) {
                        throw new InvalidArgumentException('Duplicate OSM way identifier.');
                    }
                    $ids = $element['nodes'] ?? null;
                    if (!isset($tags['highway']) || trim($tags['highway']) === ''
                        || !is_array($ids) || !array_is_list($ids) || count($ids) < 2) {
                        throw new InvalidArgumentException('Expected a highway way with ordered node references.');
                    }
                    $references += count($ids);
                    if ($references > self::MAX_REFERENCES) {
                        throw new InvalidArgumentException('Too many way node references for a bounded pilot.');
                    }
                    foreach ($ids as $nodeId) {
                        if (!is_int($nodeId) || $nodeId <= 0) {
                            throw new InvalidArgumentException('Invalid way node reference.');
                        }
                    }
                    $ways[$id] = ['nodes' => $ids, 'tags' => $tags];
                    break;
                default:
                    throw new InvalidArgumentException('Unexpected element type in the pilot query.');
            }
        }

        if ($nodes === [] || $ways === []) {
            throw new InvalidArgumentException('Snapshot must contain nodes and highway ways.');
        }

        foreach ($ways as $way) {
            foreach ($way['nodes'] as $nodeId) {
                if (!isset($nodes[$nodeId])) {
                    throw new InvalidArgumentException('Incomplete snapshot: a way references a missing node.');
                }
            }
        }

        return new OsmSnapshot(hash('sha256', $raw), $timestamp, $fixture, $nodes, $ways, $method);
    }

    /** @return array<string, string> */
    private function filterTags(mixed $raw): array
    {
        if (!is_array($raw)) {
            throw new InvalidArgumentException('Invalid OSM tags.');
        }

        $tags = [];
        foreach (self::TAGS as $key) {
            if (!array_key_exists($key, $raw)) {
                continue;
            }

            $value = $raw[$key];
            if (!is_string($value) || mb_strlen($value) > 255) {
                throw new InvalidArgumentException('Invalid OSM tag value.');
            }
            $tags[$key] = $value;
        }

        return $tags;
    }

    private function coordinate(mixed $value, int $limit): float
    {
        if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value) || abs($value) > $limit) {
            throw new InvalidArgumentException('Invalid geographic coordinate.');
        }

        return (float) $value;
    }
}
