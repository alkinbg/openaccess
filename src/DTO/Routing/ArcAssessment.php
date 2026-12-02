<?php

declare(strict_types=1);

namespace App\DTO\Routing;

final readonly class ArcAssessment
{
    /**
     * @param array<string, string> $unknown
     * @param array<string, string> $blocked
     */
    public function __construct(public bool $allowed, public array $unknown, public array $blocked)
    {
    }

    /** @return array{int, int} Lexicographic cost: unknown distance, total distance. */
    public function cost(int $distanceMm): array
    {
        return [$this->unknown === [] ? 0 : $distanceMm, $distanceMm];
    }
}
