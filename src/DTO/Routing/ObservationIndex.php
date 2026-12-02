<?php

declare(strict_types=1);

namespace App\DTO\Routing;

use App\Enum\Routing\Constraint;
use DateTimeImmutable;
use InvalidArgumentException;

final readonly class ObservationIndex
{
    /** @var array<string, array<string, list<array<string,mixed>>>> */
    private array $byTarget;

    /**
     * Input consists only of approved, non-superseded observations as of the
     * reference instant. Repository selects a complete, bounded set, not a UI page.
     */
    public function __construct(array $rows, private DateTimeImmutable $asOf)
    {
        $index = [];
        foreach ($rows as $row) {
            // A ramp observation alone cannot establish step-free access.
            // Its row remains in the graph revision but never overrides steps.
            if ($row['attribute'] === 'ramp') {
                continue;
            }
            $constraint = Constraint::from($row['attribute']);
            $value = $row['value_int'] !== null ? (int) $row['value_int'] : $row['value_code'];
            if ((!is_int($value) && !is_string($value)) || !$constraint->accepts($value)
                || new DateTimeImmutable($row['observed_at']) > $asOf
                || new DateTimeImmutable($row['reviewed_at']) > $asOf) {
                throw new InvalidArgumentException('Invalid observation in routing snapshot.');
            }
            $index[$row['feature_id']][$constraint->value][] = [
                'value' => $value,
                'expired' => new DateTimeImmutable($row['expires_at']) <= $asOf,
                'source' => 'community:'.$row['id'].'@'.$row['observed_at'].';expires='.$row['expires_at'],
            ];
        }
        $this->byTarget = $index;
    }

    public function resolve(Constraint $constraint, string $target, int|string|null $archive, bool $review, bool $reverse = false): ConstraintEvidence
    {
        $values = [];
        $sources = ['osm:'.$target];
        $expired = false;
        foreach ($this->byTarget[$target][$constraint->value] ?? [] as $observation) {
            $sources[] = $observation['source'];
            if ($observation['expired']) {
                $expired = true;
                continue;
            }
            $value = $observation['value'];
            $values[] = $reverse && $constraint === Constraint::Incline ? -$value : $value;
        }

        return new ConstraintEvidence($constraint, $target, $archive, $values, $expired, $review, $sources);
    }
}
