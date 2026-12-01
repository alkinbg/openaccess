<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mapping;

use App\Service\Mapping\OsmSnapshotReader;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OsmSnapshotReaderTest extends TestCase
{
    public function testMissingValuesAndDirectionArePreservedWithoutInference(): void
    {
        $snapshot = (new OsmSnapshotReader())->decode(self::fixture(), true);
        self::assertTrue($snapshot->fixture);
        self::assertCount(9, $snapshot->nodes);
        self::assertCount(8, $snapshot->ways);
        self::assertSame([2, 1], $snapshot->ways[102]['nodes']);
        self::assertArrayNotHasKey('width', $snapshot->ways[102]['tags']);
        self::assertSame('unknown', $snapshot->ways[103]['tags']['surface']);
        self::assertSame('-4%', $snapshot->ways[101]['tags']['incline']);
        self::assertSame('private', $snapshot->ways[103]['tags']['foot']);
    }

    public function testFixtureCannotBeImportedAsRealOsm(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new OsmSnapshotReader())->decode(self::fixture());
    }

    #[DataProvider('invalidSnapshots')]
    public function testRejectsIncompleteOrInvalidData(string $case): void
    {
        $data = json_decode(self::fixture(), true, flags: JSON_THROW_ON_ERROR);
        switch ($case) {
            case 'remark':
                $data['remark'] = 'runtime error: timeout';
                break;
            case 'missing_node':
                array_shift($data['elements']);
                break;
            case 'duplicate_node':
                $data['elements'][] = $data['elements'][0];
                break;
            case 'invalid_coordinate':
                $data['elements'][0]['lat'] = 91;
                break;
            case 'timestamp':
                $data['osm3s']['timestamp_osm_base'] = '2026-02-31T00:00:00Z';
                break;
            case 'empty':
                $data['elements'] = [];
                break;
        }

        $this->expectException(InvalidArgumentException::class);
        (new OsmSnapshotReader())->decode(json_encode($data, JSON_THROW_ON_ERROR), true);
    }

    public static function invalidSnapshots(): iterable
    {
        foreach (['remark', 'missing_node', 'duplicate_node', 'invalid_coordinate', 'timestamp', 'empty'] as $case) {
            yield $case => [$case];
        }
    }


    public function testRegionalPbfSourceMethodIsPreserved(): void
    {
        $data = json_decode(self::fixture(), true, flags: JSON_THROW_ON_ERROR);
        $data['osm3s']['copyright'] = 'OpenStreetMap contributors — https://www.openstreetmap.org/copyright — ODbL-1.0';
        $data['osm3s']['source_method'] = 'geofabrik-pbf';
        $snapshot = (new OsmSnapshotReader())->decode(json_encode($data, JSON_THROW_ON_ERROR));
        self::assertSame('geofabrik-pbf', $snapshot->sourceMethod);

        $data['osm3s']['source_method'] = 'unrecognized';
        $this->expectException(InvalidArgumentException::class);
        (new OsmSnapshotReader())->decode(json_encode($data, JSON_THROW_ON_ERROR));
    }

    private static function fixture(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/Mapping/synthetic-overpass.json');
    }
}
