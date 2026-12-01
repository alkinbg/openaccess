<?php

declare(strict_types=1);

namespace App\DTO\Mapping;

final readonly class OsmSnapshot
{
    /**
     * @param array<int, array{lat: float, lon: float, tags: array<string, string>}> $nodes
     * @param array<int, array{nodes: list<int>, tags: array<string, string>}> $ways
     */
    public function __construct(
        public string $sha256,
        public string $sourceBaseAt,
        public bool $fixture,
        public array $nodes,
        public array $ways,
        public string $sourceMethod = 'overpass',
    ) {
    }
}
