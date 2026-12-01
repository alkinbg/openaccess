<?php

declare(strict_types=1);

use App\Service\Mapping\OsmSnapshotReader;

require dirname(__DIR__).'/vendor/autoload.php';

if ($argc !== 3 || file_exists($argv[2])) {
    fwrite(STDERR, "Usage: php scripts/prepare-pilot-snapshot.php raw.json new-filtered.json\n");
    exit(2);
}

$snapshot = (new OsmSnapshotReader())->read($argv[1]);
$elements = [];
$nodes = $snapshot->nodes;
$ways = $snapshot->ways;
ksort($nodes);
ksort($ways);
foreach ($nodes as $id => $node) {
    $elements[] = ['type' => 'node', 'id' => $id, 'lat' => $node['lat'], 'lon' => $node['lon'], 'tags' => (object) $node['tags']];
}
foreach ($ways as $id => $way) {
    $elements[] = ['type' => 'way', 'id' => $id, 'nodes' => $way['nodes'], 'tags' => (object) $way['tags']];
}
$data = json_encode([
    'version' => 0.6,
    'generator' => 'OpenAccess allowlisted research snapshot v1',
    'osm3s' => [
        'timestamp_osm_base' => $snapshot->sourceBaseAt,
        'source_method' => $snapshot->sourceMethod,
        'copyright' => '© OpenStreetMap contributors — https://www.openstreetmap.org/copyright — ODbL-1.0',
    ],
    'elements' => $elements,
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";

$handle = fopen($argv[2], 'xb');
if ($handle === false) {
    throw new RuntimeException('Cannot create a new filtered snapshot.');
}
$written = fwrite($handle, $data);
fclose($handle);
if ($written !== strlen($data)) {
    unlink($argv[2]);
    throw new RuntimeException('Incomplete filtered snapshot write.');
}

echo json_encode([
    'raw_source_sha256' => $snapshot->sha256,
    'filtered_source_sha256' => hash('sha256', $data),
    'source_base_at' => $snapshot->sourceBaseAt,
    'source_method' => $snapshot->sourceMethod,
    'filter_revision' => 1,
    'source_license' => 'ODbL-1.0',
    'attribution' => '© OpenStreetMap contributors — https://www.openstreetmap.org/copyright',
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
