<?php

declare(strict_types=1);

namespace App\DTO\Routing;

use App\Enum\Routing\Constraint;
use InvalidArgumentException;

final readonly class Traversal
{
    public const array CHECKS = [
        'access' => Constraint::Access,
        'direction' => Constraint::Direction,
        'wheelchair' => Constraint::Wheelchair,
        'barrier' => Constraint::Barrier,
        'width' => Constraint::Width,
        'incline' => Constraint::Incline,
        'surface' => Constraint::Surface,
        'steps' => Constraint::Steps,
        'obstruction' => Constraint::Obstruction,
        'from_access' => Constraint::Access,
        'from_wheelchair' => Constraint::Wheelchair,
        'from_barrier' => Constraint::Barrier,
        'from_kerb' => Constraint::KerbHeight,
        'from_obstruction' => Constraint::Obstruction,
        'to_access' => Constraint::Access,
        'to_wheelchair' => Constraint::Wheelchair,
        'to_barrier' => Constraint::Barrier,
        'to_kerb' => Constraint::KerbHeight,
        'to_obstruction' => Constraint::Obstruction,
    ];

    /** @param array<string, ConstraintEvidence> $checks */
    public function __construct(
        public string $id,
        public string $featureId,
        public string $from,
        public string $to,
        public int $distanceMm,
        public array $checks,
    ) {
        if ($id === '' || $featureId === '' || $from === $to || $distanceMm < 1 || $distanceMm > 100000000
            || array_diff_key(self::CHECKS, $checks) !== [] || array_diff_key($checks, self::CHECKS) !== []) {
            throw new InvalidArgumentException('Invalid directed traversal.');
        }
        foreach (self::CHECKS as $key => $constraint) {
            if (!$checks[$key] instanceof ConstraintEvidence || $checks[$key]->constraint !== $constraint) {
                throw new InvalidArgumentException('Missing or mismatched required traversal check.');
            }
        }
    }
}
