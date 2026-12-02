<?php

declare(strict_types=1);

namespace App\DTO\Routing;

use InvalidArgumentException;

final readonly class RoutingGraph
{
    public const int MAX_NODES = 5000;
    public const int MAX_ARCS = 8000;

    /** @var array<string, true> */
    public array $nodes;

    /** @var array<string, Traversal> */
    public array $arcs;

    /** @var array<string, list<Traversal>> */
    public array $outgoing;

    /**
     * @param list<string> $nodeIds
     * @param list<Traversal> $arcs
     * @param array<string, mixed> $provenance
     */
    public function __construct(
        array $nodeIds,
        array $arcs,
        public string $sourceKind,
        public string $revision,
        public array $provenance = [],
    ) {
        if (!in_array($sourceKind, ['fixture', 'osm-archive'], true)
            || !preg_match('/\A[0-9a-f]{64}\z/D', $revision)
            || count($nodeIds) > self::MAX_NODES || count($arcs) > self::MAX_ARCS
            || $nodeIds === []) {
            throw new InvalidArgumentException('Invalid or oversized experimental graph.');
        }
        $nodes = [];
        $outgoing = [];
        foreach ($nodeIds as $node) {
            if (!is_string($node) || !preg_match('/\A[A-Za-z][A-Za-z0-9_-]{0,63}\z/D', $node) || isset($nodes[$node])) {
                throw new InvalidArgumentException('Invalid or duplicate graph node.');
            }
            $nodes[$node] = true;
            $outgoing[$node] = [];
        }
        ksort($nodes, SORT_STRING);
        $byId = [];
        foreach ($arcs as $arc) {
            if (!$arc instanceof Traversal || !isset($nodes[$arc->from], $nodes[$arc->to]) || isset($byId[$arc->id])) {
                throw new InvalidArgumentException('Duplicate traversal or absent endpoint.');
            }
            $byId[$arc->id] = $arc;
        }
        ksort($byId, SORT_STRING);
        foreach ($byId as $arc) {
            $outgoing[$arc->from][] = $arc;
        }
        $this->nodes = $nodes;
        $this->arcs = $byId;
        $this->outgoing = $outgoing;
    }
}
