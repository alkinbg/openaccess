<?php

declare(strict_types=1);

namespace App\Tests\Support\Pilot;

use DateTimeImmutable;
use InvalidArgumentException;

/** Test-only candidate comparison for a single fact, not a field evaluator. */
final class SyntheticNumericPolicy
{
    public function assess(
        SyntheticNumericEvidence $evidence,
        string $target,
        string $attribute,
        DateTimeImmutable $asOf,
        ?int $minimum = null,
        ?int $maximum = null,
    ): ?bool {
        if (($minimum === null && $maximum === null)
            || ($minimum !== null && $maximum !== null && $minimum > $maximum)) {
            throw new InvalidArgumentException('Invalid fictional limits.');
        }
        if ($evidence->target !== $target || $evidence->attribute !== $attribute
            || !$evidence->completeExtent || $evidence->method === null || trim($evidence->method) === ''
            || !$evidence->independentReview || $evidence->reviewedAt === null
            || $evidence->observedAt > $asOf || $evidence->recordedAt > $asOf
            || $evidence->reviewedAt > $asOf || $evidence->expiresAt <= $asOf
            || $evidence->lower === null || $evidence->upper === null) {
            return null;
        }
        if (($minimum !== null && $evidence->upper < $minimum)
            || ($maximum !== null && $evidence->lower > $maximum)) {
            return false;
        }
        if (($minimum !== null && $evidence->lower < $minimum)
            || ($maximum !== null && $evidence->upper > $maximum)) {
            return null;
        }

        return true;
    }
}
