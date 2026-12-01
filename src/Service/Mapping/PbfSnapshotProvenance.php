<?php

declare(strict_types=1);

namespace App\Service\Mapping;

use App\DTO\Mapping\OsmSnapshot;
use InvalidArgumentException;
use JsonException;

final class PbfSnapshotProvenance
{
    private const int MAX_METADATA_BYTES = 65_536;

    public function verify(string $manifestPath, OsmSnapshot $snapshot, string $specificationPath): string
    {
        $path = $manifestPath !== '' ? realpath($manifestPath) : false;
        if ($path === false || !is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException('A readable local PBF source manifest is required.');
        }

        $raw = file_get_contents($path, false, null, 0, self::MAX_METADATA_BYTES + 1);
        if ($raw === false || strlen($raw) > self::MAX_METADATA_BYTES) {
            throw new InvalidArgumentException('PBF source manifest exceeds the size limit or cannot be read.');
        }

        try {
            $manifest = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Invalid PBF source manifest JSON.', previous: $exception);
        }

        if (!is_array($manifest)
            || $snapshot->sourceMethod !== 'geofabrik-pbf'
            || ($manifest['source_method'] ?? null) !== $snapshot->sourceMethod
            || ($manifest['snapshot_sha256'] ?? null) !== $snapshot->sha256
            || ($manifest['source_base_at'] ?? null) !== $snapshot->sourceBaseAt) {
            throw new InvalidArgumentException('PBF source manifest does not describe the selected snapshot.');
        }

        $digest = $manifest['extraction_spec_sha256'] ?? null;
        if (!is_string($digest) || !preg_match('/\A[0-9a-f]{64}\z/', $digest)) {
            throw new InvalidArgumentException('PBF source manifest requires the original extraction specification SHA-256.');
        }

        $specification = $this->readArchivedSpecification($specificationPath, $digest);
        if (($specification['source_method'] ?? null) !== $snapshot->sourceMethod
            || ($specification['area_key'] ?? null) !== PilotArea::KEY
            || ($specification['bbox'] ?? null) !== [PilotArea::WEST, PilotArea::SOUTH, PilotArea::EAST, PilotArea::NORTH]) {
            throw new InvalidArgumentException('The archived extraction specification does not match the supported pilot area.');
        }

        return $digest;
    }

    /** @return array<string, mixed> */
    private function readArchivedSpecification(string $path, string $digest): array
    {
        $path = $path !== '' ? realpath($path) : false;
        if ($path === false || !is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException('A readable local archived PBF extraction specification is required.');
        }

        $raw = file_get_contents($path, false, null, 0, self::MAX_METADATA_BYTES + 1);
        if ($raw === false || strlen($raw) > self::MAX_METADATA_BYTES
            || hash('sha256', $raw) !== $digest) {
            throw new InvalidArgumentException('PBF source manifest refers to a different extraction specification.');
        }

        try {
            $specification = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Invalid archived PBF extraction specification JSON.', previous: $exception);
        }

        if (!is_array($specification)) {
            throw new InvalidArgumentException('Invalid archived PBF extraction specification.');
        }

        return $specification;
    }
}
