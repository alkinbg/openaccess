<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mapping;

use App\DTO\Mapping\OsmSnapshot;
use App\Service\Mapping\PbfSnapshotProvenance;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PbfSnapshotProvenanceTest extends TestCase
{
    private const string SNAPSHOT_SHA = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const string SOURCE_DATE = '2026-11-30T21:26:17Z';

    private string $manifestPath;
    private string $specificationPath;

    protected function setUp(): void
    {
        $this->manifestPath = tempnam(sys_get_temp_dir(), 'oa-manifest-');
        $this->specificationPath = tempnam(sys_get_temp_dir(), 'oa-spec-');
        file_put_contents($this->specificationPath, $this->specification(1));
    }

    protected function tearDown(): void
    {
        unlink($this->manifestPath);
        unlink($this->specificationPath);
    }

    public function testMatchingManifestReturnsOriginalSpecificationDigest(): void
    {
        $manifest = $this->manifest();
        file_put_contents($this->manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));

        self::assertSame(
            $manifest['extraction_spec_sha256'],
            (new PbfSnapshotProvenance())->verify($this->manifestPath, $this->snapshot(), $this->specificationPath),
        );
    }

    #[DataProvider('invalidFields')]
    public function testRejectsMismatchedOrMissingProvenance(string $field, ?string $value): void
    {
        $manifest = $this->manifest();
        if ($value === null) {
            unset($manifest[$field]);
        } else {
            $manifest[$field] = $value;
        }
        file_put_contents($this->manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));

        $this->expectException(InvalidArgumentException::class);
        (new PbfSnapshotProvenance())->verify($this->manifestPath, $this->snapshot(), $this->specificationPath);
    }

    public static function invalidFields(): iterable
    {
        yield 'changed method' => ['source_method', 'overpass'];
        yield 'changed snapshot' => ['snapshot_sha256', str_repeat('b', 64)];
        yield 'changed date' => ['source_base_at', '2026-12-01T00:00:00Z'];
        yield 'missing specification' => ['extraction_spec_sha256', null];
        yield 'changed specification' => ['extraction_spec_sha256', str_repeat('b', 64)];
        yield 'invalid specification' => ['extraction_spec_sha256', 'not-a-digest'];
    }

    public function testWrongArchivedSpecificationCannotRelabelOldSnapshot(): void
    {
        file_put_contents($this->manifestPath, json_encode($this->manifest(), JSON_THROW_ON_ERROR));
        file_put_contents($this->specificationPath, $this->specification(2));

        $this->expectExceptionMessage('different extraction specification');
        (new PbfSnapshotProvenance())->verify($this->manifestPath, $this->snapshot(), $this->specificationPath);
    }

    public function testHistoricalSpecificationRemainsUsableAfterNewCaptureRevision(): void
    {
        $manifest = $this->manifest();
        file_put_contents($this->manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));
        $newSpecification = tempnam(sys_get_temp_dir(), 'oa-spec-v2-');

        try {
            file_put_contents($newSpecification, $this->specification(2));
            self::assertNotSame(hash_file('sha256', $newSpecification), $manifest['extraction_spec_sha256']);
            self::assertSame(
                $manifest['extraction_spec_sha256'],
                (new PbfSnapshotProvenance())->verify($this->manifestPath, $this->snapshot(), $this->specificationPath),
            );
        } finally {
            unlink($newSpecification);
        }
    }

    public function testManifestMatchingDifferentPilotBoundsIsRejected(): void
    {
        $specification = json_decode($this->specification(1), true, flags: JSON_THROW_ON_ERROR);
        $specification['bbox'][0] = 25.0;
        file_put_contents($this->specificationPath, json_encode($specification, JSON_THROW_ON_ERROR));
        file_put_contents($this->manifestPath, json_encode($this->manifest(), JSON_THROW_ON_ERROR));

        $this->expectExceptionMessage('does not match the supported pilot area');
        (new PbfSnapshotProvenance())->verify($this->manifestPath, $this->snapshot(), $this->specificationPath);
    }

    public function testMissingArchivedSpecificationIsRejected(): void
    {
        file_put_contents($this->manifestPath, json_encode($this->manifest(), JSON_THROW_ON_ERROR));

        $this->expectExceptionMessage('archived PBF extraction specification is required');
        (new PbfSnapshotProvenance())->verify($this->manifestPath, $this->snapshot(), '');
    }

    public function testMissingManifestIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new PbfSnapshotProvenance())->verify('', $this->snapshot(), $this->specificationPath);
    }

    private function snapshot(): OsmSnapshot
    {
        return new OsmSnapshot(self::SNAPSHOT_SHA, self::SOURCE_DATE, false, [], [], 'geofabrik-pbf');
    }

    private function specification(int $revision): string
    {
        return json_encode([
            'revision' => $revision,
            'area_key' => 'ruse-centre-v1',
            'bbox' => [25.948, 43.844, 25.961, 43.853],
            'source_method' => 'geofabrik-pbf',
        ], JSON_THROW_ON_ERROR);
    }

    private function manifest(): array
    {
        return [
            'source_method' => 'geofabrik-pbf',
            'snapshot_sha256' => self::SNAPSHOT_SHA,
            'source_base_at' => self::SOURCE_DATE,
            'extraction_spec_sha256' => hash_file('sha256', $this->specificationPath),
        ];
    }
}
