<?php

declare(strict_types=1);

namespace App\Tests\Support\Pilot;

use DateTimeImmutable;
use InvalidArgumentException;

/** Bounded test-only experiment for one numeric attribute on one exact fixture target. */
final readonly class SyntheticEvidenceHistory
{
    public function __construct(private SyntheticNumericPolicy $policy)
    {
    }

    /**
     * @param list<SyntheticEvidenceRecord> $records
     * @return 'compatible'|'incompatible'|'unknown'|'conflict'|'review-required'|'archived-restriction'
     */
    public function assess(
        array $records,
        string $target,
        string $attribute,
        DateTimeImmutable $asOf,
        ?int $minimum = null,
        ?int $maximum = null,
        bool $archivedRestriction = false,
    ): string {
        if (!array_is_list($records) || count($records) > 128
            || !str_starts_with($target, 'fixture:') || $target === 'fixture:'
            || ($minimum === null && $maximum === null)
            || ($minimum !== null && $maximum !== null && $minimum > $maximum)) {
            throw new InvalidArgumentException('Invalid fictional history query.');
        }
        $byId = $this->index($records);
        if ($archivedRestriction) {
            return 'archived-restriction';
        }

        $reviewed = [];
        $children = [];
        foreach ($byId as $record) {
            $fact = $record->evidence;
            if ($fact->target !== $target || $fact->attribute !== $attribute || $fact->recordedAt > $asOf) {
                continue;
            }
            // No resolution events exist in this experiment, so a dispute remains unresolved.
            if ($record->disputedAt($asOf)) {
                return 'review-required';
            }
            if (!$record->independentlyReviewedAt($asOf)) {
                continue;
            }
            $reviewed[] = $record;
            if ($record->supersedes !== null) {
                // A reviewed descendant cannot establish an unreviewed link
                // retroactively. Keep the chain unresolved until explicitly reviewed.
                if (!$byId[$record->supersedes]->independentlyReviewedAt($fact->reviewedAt)) {
                    return 'review-required';
                }
                $children[$record->supersedes][] = $record->id;
            }
        }
        foreach ($children as $replacements) {
            if (count($replacements) > 1) {
                return 'conflict';
            }
        }

        $active = [];
        $historicalRestriction = false;
        foreach ($reviewed as $record) {
            $fact = $record->evidence;
            // A reviewed correction remains effective even if the replacement later expires or is withdrawn.
            if (isset($children[$record->id]) || $record->withdrawnAt($asOf) || $fact->expiresAt <= $asOf) {
                if ($this->policy->assess($fact, $target, $attribute, $fact->reviewedAt, $minimum, $maximum) === false) {
                    $historicalRestriction = true;
                }
                continue;
            }
            $active[] = $record;
        }
        if ($active === []) {
            return $historicalRestriction ? 'review-required' : 'unknown';
        }

        $lower = null;
        $upper = null;
        $hasUnknown = false;
        $hasRestriction = false;
        foreach ($active as $record) {
            $fact = $record->evidence;
            $result = $this->policy->assess($fact, $target, $attribute, $asOf, $minimum, $maximum);
            if ($result === null) {
                $hasUnknown = true;
            } elseif ($result === false) {
                $hasRestriction = true;
            }
            if ($fact->completeExtent && $fact->method !== null && trim($fact->method) !== '' && $fact->lower !== null) {
                $lower = $lower === null ? $fact->lower : max($lower, $fact->lower);
                $upper = $upper === null ? $fact->upper : min($upper, $fact->upper);
            }
        }
        if ($lower !== null && $lower > $upper) {
            return 'conflict';
        }
        if ($hasRestriction) {
            return 'incompatible';
        }
        if ($historicalRestriction) {
            return 'review-required';
        }

        return $hasUnknown ? 'unknown' : 'compatible';
    }

    /** @param list<SyntheticEvidenceRecord> $records @return array<string, SyntheticEvidenceRecord> */
    private function index(array $records): array
    {
        $byId = [];
        foreach ($records as $record) {
            if (!$record instanceof SyntheticEvidenceRecord || isset($byId[$record->id])) {
                throw new InvalidArgumentException('Invalid or duplicate fictional record.');
            }
            $byId[$record->id] = $record;
        }
        foreach ($byId as $record) {
            if ($record->supersedes === null) {
                continue;
            }
            $parent = $byId[$record->supersedes] ?? null;
            if ($parent === null || $parent->evidence->target !== $record->evidence->target
                || $parent->evidence->attribute !== $record->evidence->attribute
                || $parent->evidence->recordedAt >= $record->evidence->recordedAt) {
                throw new InvalidArgumentException('Invalid fictional correction link.');
            }
        }

        return $byId;
    }
}
