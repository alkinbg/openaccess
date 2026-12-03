<?php

declare(strict_types=1);

namespace App\Tests\Support\Pilot;

use DateTimeImmutable;
use InvalidArgumentException;

/** Test-only comparison of fictional grade extrema on a fixed reference axis. */
final readonly class SyntheticGradePolicy
{
    public function __construct(private SyntheticNumericPolicy $policy)
    {
    }

    /**
     * Cross grade is the signed extremum of absolute magnitude over the extent,
     * not the mean. All limits are illustrative integer tenths of a percent.
     * A positive result covers grade only, not permission to travel.
     */
    public function assess(
        string $axisTarget,
        bool $reverse,
        ?SyntheticNumericEvidence $minimumGrade,
        ?SyntheticNumericEvidence $maximumGrade,
        ?SyntheticNumericEvidence $crossGrade,
        DateTimeImmutable $asOf,
        int $maximumUphill,
        int $maximumDownhill,
        int $maximumCross,
    ): ?bool {
        if (!preg_match('/\Afixture:[a-zA-Z0-9:-]+:source-axis\z/', $axisTarget)) {
            throw new InvalidArgumentException('Expected an exact fictional source axis.');
        }
        foreach ([$maximumUphill, $maximumDownhill, $maximumCross] as $limit) {
            if ($limit < 0 || $limit > 1000) {
                throw new InvalidArgumentException('Invalid fictional grade limit.');
            }
        }

        // Reversing [min,max] gives [-max,-min]. Compare in the original
        // reference axis by swapping uphill and downhill limits instead.
        $lower = $reverse ? -$maximumUphill : -$maximumDownhill;
        $upper = $reverse ? $maximumDownhill : $maximumUphill;
        $longitudinal = $this->longitudinal($axisTarget, $minimumGrade, $maximumGrade, $asOf, $lower, $upper);
        $cross = $crossGrade === null ? null : $this->policy->assess(
            $crossGrade, $axisTarget, 'cross-grade', $asOf, -$maximumCross, $maximumCross,
        );
        if ($longitudinal === false || $cross === false) {
            return false;
        }

        return $longitudinal === true && $cross === true ? true : null;
    }

    private function longitudinal(
        string $target,
        ?SyntheticNumericEvidence $minimum,
        ?SyntheticNumericEvidence $maximum,
        DateTimeImmutable $asOf,
        int $lower,
        int $upper,
    ): ?bool {
        if ($minimum !== null && $maximum !== null
            && ($minimum->observedAt != $maximum->observedAt
                || $minimum->method !== $maximum->method
                || ($minimum->value !== null && $maximum->value !== null && $minimum->value > $maximum->value))) {
            return null;
        }
        $minResult = $minimum === null ? null : $this->policy->assess(
            $minimum, $target, 'minimum-longitudinal-grade', $asOf, $lower, $upper,
        );
        $maxResult = $maximum === null ? null : $this->policy->assess(
            $maximum, $target, 'maximum-longitudinal-grade', $asOf, $lower, $upper,
        );
        if ($minResult === false || $maxResult === false) {
            return false;
        }

        return $minResult === true && $maxResult === true ? true : null;
    }
}
