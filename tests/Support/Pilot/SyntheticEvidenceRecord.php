<?php

declare(strict_types=1);

namespace App\Tests\Support\Pilot;

use DateTimeImmutable;
use InvalidArgumentException;

/** Immutable fictional history entry; not a real collection or review ledger. */
final readonly class SyntheticEvidenceRecord
{
    public function __construct(
        public string $id,
        public SyntheticNumericEvidence $evidence,
        public ?string $supersedes = null,
        public ?DateTimeImmutable $withdrawnAt = null,
        public ?DateTimeImmutable $disputedAt = null,
    ) {
        if (!preg_match('/\Afixture:[a-zA-Z0-9:-]+\z/', $id)
            || $supersedes === $id
            || ($withdrawnAt !== null && $withdrawnAt < $evidence->recordedAt)
            || ($disputedAt !== null && $disputedAt < $evidence->recordedAt)) {
            throw new InvalidArgumentException('Invalid fictional history entry.');
        }
    }

    public function independentlyReviewedAt(DateTimeImmutable $asOf): bool
    {
        $review = $this->evidence->reviewedAt;

        return $this->evidence->independentReview && $review !== null && $review <= $asOf
            && $review < $this->evidence->expiresAt
            && ($this->withdrawnAt === null || $review < $this->withdrawnAt)
            && ($this->disputedAt === null || $review < $this->disputedAt);
    }

    public function withdrawnAt(DateTimeImmutable $asOf): bool
    {
        return $this->withdrawnAt !== null && $this->withdrawnAt <= $asOf;
    }

    public function disputedAt(DateTimeImmutable $asOf): bool
    {
        return $this->disputedAt !== null && $this->disputedAt <= $asOf;
    }
}
