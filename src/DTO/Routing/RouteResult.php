<?php

declare(strict_types=1);

namespace App\DTO\Routing;

use App\Enum\Routing\UnknownPolicy;

final readonly class RouteResult
{
    /**
     * @param list<array{arc: Traversal, assessment: ArcAssessment}> $steps
     * @param array{int, int}|null $cost
     */
    public function __construct(
        public string $status,
        public string $graphRevision,
        public UnknownPolicy $policy,
        public array $steps = [],
        public ?array $cost = null,
        public array $exclusions = [],
    ) {
    }

    public function distanceMm(): ?int
    {
        return $this->cost[1] ?? null;
    }

    public function unknownDistanceMm(): ?int
    {
        return $this->cost[0] ?? null;
    }
}
