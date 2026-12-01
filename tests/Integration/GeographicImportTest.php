<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Service\Mapping\GeographicAuditService;
use App\Service\Mapping\OsmImportService;
use App\Service\Mapping\OsmSnapshotReader;
use App\Service\Mapping\PilotArea;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class GeographicImportTest extends KernelTestCase
{
    public function testVersionedImportAndCoverageUseSourceTopologyWithoutFabrication(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $db = $container->get(Connection::class);
        $db->beginTransaction();

        try {
            $reader = $container->get(OsmSnapshotReader::class);
            $importer = $container->get(OsmImportService::class);
            $audit = $container->get(GeographicAuditService::class);
            $path = dirname(__DIR__).'/Fixtures/Mapping/synthetic-overpass.json';
            $snapshot = $reader->read($path, true);
            $query = hash('sha256', 'openaccess synthetic fixture v1');
            $id = $importer->import($snapshot, $query);
            self::assertSame($id, $importer->import($snapshot, $query));
            $report = $audit->audit($id);

            self::assertSame(PilotArea::KEY, $report['snapshot']['area_key']);
            self::assertSame('fixture', $report['snapshot']['source_kind']);
            self::assertSame('synthetic', $report['snapshot']['source_license']);
            self::assertSame($snapshot->sha256, $report['snapshot']['source_sha256']);
            self::assertSame(1, $report['snapshot']['skipped_outside_edges']);
            self::assertSame(1, $report['snapshot']['skipped_zero_length_edges']);
            self::assertSame(1, $report['ways']['area_ways']);
            self::assertSame(1, $report['ways']['road_ways_with_sidewalk_tag']);
            self::assertSame(8, $report['nodes']['nodes_inside']);
            self::assertSame(1, $report['nodes']['crossing_nodes']);
            self::assertSame(1, $report['nodes']['kerb_tagged_nodes']);

            self::assertSame(9, $report['all_nodes']);
            self::assertSame(6, $report['all_linear_edges']);
            $candidates = $report['pedestrian_candidates'];
            self::assertSame(5, $candidates['source_edges']);
            self::assertSame(4, $candidates['distinct_geometries']);
            self::assertSame(1, $candidates['duplicate_geometry_groups']);
            self::assertSame(1, $candidates['duplicate_geometry_edges']);
            self::assertSame(2, $candidates['connected_components_by_node_id']);
            self::assertSame(3, $candidates['largest_component_nodes']);
            self::assertSame(6, $candidates['candidate_endpoint_nodes']);
            self::assertSame(1, $candidates['step_edges']);
            self::assertSame(3, $candidates['tag_presence_by_source_edge']['surface']['tagged_edges']);
            self::assertSame(2, $candidates['tag_presence_by_source_edge']['width']['tagged_edges']);
            self::assertGreaterThan(0.0, $candidates['distinct_geometry_metres']);
            self::assertGreaterThan($candidates['distinct_geometry_metres'], $candidates['source_edge_metres']);

            $params = ['id' => $id];
            self::assertSame(6, (int) $db->fetchOne('SELECT COUNT(*) FROM geo_segment WHERE snapshot_id = :id', $params));
            self::assertSame(4326, (int) $db->fetchOne('SELECT ST_SRID(geom) FROM geo_segment WHERE snapshot_id = :id LIMIT 1', $params));
            self::assertSame('private', $db->fetchOne("SELECT tags->>'foot' FROM geo_way WHERE snapshot_id = :id AND osm_id = 103", $params));
            self::assertNull($db->fetchOne("SELECT tags->>'width' FROM geo_way WHERE snapshot_id = :id AND osm_id = 102", $params));

            $raw = (string) file_get_contents($path);
            $updated = $reader->decode(str_replace('2026-01-01T00:00:00Z', '2026-01-02T00:00:00Z', $raw), true);
            $newId = $importer->import($updated, $query);
            self::assertNotSame($id, $newId);
            self::assertSame($report, $audit->audit($id));
        } finally {
            $db->rollBack();
        }
    }

    public function testOutOfBoundsImportRollsBackAllRecords(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $db = $container->get(Connection::class);
        $data = json_decode((string) file_get_contents(dirname(__DIR__).'/Fixtures/Mapping/synthetic-overpass.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($data['elements'] as &$element) {
            if ($element['type'] === 'node') {
                $element['lat'] = 40.0;
            }
        }
        unset($element);
        $snapshot = $container->get(OsmSnapshotReader::class)->decode(json_encode($data, JSON_THROW_ON_ERROR), true);
        $query = hash('sha256', 'openaccess synthetic fixture v1');
        $before = (int) $db->fetchOne('SELECT COUNT(*) FROM geo_snapshot');
        try {
            $container->get(OsmImportService::class)->import($snapshot, $query);
            self::fail('An out-of-bounds import must be rejected.');
        } catch (\InvalidArgumentException $exception) {
            self::assertStringContainsString('No linear segments', $exception->getMessage());
        }

        self::assertSame($before, (int) $db->fetchOne('SELECT COUNT(*) FROM geo_snapshot'));
        self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM geo_snapshot WHERE source_sha256 = :sha', ['sha' => $snapshot->sha256]));
    }
}
