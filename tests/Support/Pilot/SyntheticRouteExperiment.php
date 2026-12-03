<?php

declare(strict_types=1);

namespace App\Tests\Support\Pilot;

use DateTimeImmutable;
use InvalidArgumentException;

/** Test-only composition of fictional checks. Not a real field policy. */
final readonly class SyntheticRouteExperiment
{
    public function __construct(
        private SyntheticEvidenceHistory $history,
        private SyntheticGradePolicy $grades,
        private SyntheticMovementSearch $search,
    ) {
    }

    /**
     * @param array<string, array{axis: string, a: string, b: string, reverse: bool, mm: int, access: ?bool, entry: ?bool, exit: ?bool, records: list<SyntheticEvidenceRecord>}> $segments
     * @param array<string, array<string, ?bool>> $transitions
     * @param list<string> $starts
     * @param list<string> $finishes
     */
    public function distance(
        array $segments,
        array $transitions,
        string $start,
        string $finish,
        array $starts,
        array $finishes,
        DateTimeImmutable $asOf,
        int $minimumWidth,
        int $maximumKerb,
        int $uphill,
        int $downhill,
        int $cross,
    ): ?int {
        if (count($segments) > 32 || $minimumWidth < 1 || $minimumWidth > 100000
            || $maximumKerb < 0 || $maximumKerb > 100000
            || min($uphill, $downhill, $cross) < 0 || max($uphill, $downhill, $cross) > 1000) {
            throw new InvalidArgumentException('Invalid fictional route limits.');
        }
        $checked = [];
        $axes = [];
        $axisEvidence = [];
        $recordsById = [];
        foreach ($segments as $id => $segment) {
            $axis = $segment['axis'];
            $reverse = $segment['reverse'];
            if (!preg_match('/\Afixture:[a-zA-Z0-9:-]+:source-axis\z/', $axis)
                || $id !== $axis.($reverse ? ':reverse' : ':forward')) {
                throw new InvalidArgumentException('Invalid fictional directed segment identity.');
            }
            $geometry = [$segment['a'], $segment['b'], $segment['mm']];
            if (isset($axes[$axis]) && $axes[$axis] !== $geometry) {
                throw new InvalidArgumentException('Inconsistent fictional source axis.');
            }
            $axes[$axis] = $geometry;
            $records = $segment['records'];
            // All records are validated by the history evaluator, even if an
            // explicit access restriction would otherwise exclude this segment.
            $width = $this->history->assess($records, $id, 'minimum-width', $asOf, minimum: $minimumWidth);
            $entry = $this->history->assess($records, $id.':entry', 'kerb-height', $asOf, maximum: $maximumKerb);
            $exit = $this->history->assess($records, $id.':exit', 'kerb-height', $asOf, maximum: $maximumKerb);
            $gradeRecords = [];
            foreach ($records as $record) {
                $fact = $record->evidence;
                // Reject misfiled evidence rather than silently omitting a
                // potentially conflicting observation from its actual target.
                $attributes = match ($fact->target) {
                    $id => ['minimum-width'],
                    $id.':entry', $id.':exit' => ['kerb-height'],
                    $axis => ['minimum-longitudinal-grade', 'maximum-longitudinal-grade', 'cross-grade'],
                    default => [],
                };
                if (!in_array($fact->attribute, $attributes, true)) {
                    throw new InvalidArgumentException('Misbound fictional route evidence.');
                }
                if (isset($recordsById[$record->id]) && $recordsById[$record->id] != $record) {
                    throw new InvalidArgumentException('Conflicting fictional record identity.');
                }
                $recordsById[$record->id] = $record;
                if ($fact->target === $axis) {
                    $gradeRecords[$record->id] = $record;
                }
            }
            ksort($gradeRecords);
            if (isset($axisEvidence[$axis]) && $axisEvidence[$axis] != $gradeRecords) {
                throw new InvalidArgumentException('Conflicting fictional source-axis records.');
            }
            $axisEvidence[$axis] = $gradeRecords;
            $grade = $this->grade(array_values($gradeRecords), $axis, $reverse, $asOf, $uphill, $downhill, $cross);
            $checked[$id] = [
                'from' => $reverse ? $segment['b'] : $segment['a'],
                'to' => $reverse ? $segment['a'] : $segment['b'],
                'mm' => $segment['mm'],
                'segment' => $segment['access'] === true && $width === 'compatible' && $grade === true,
                'entry' => $segment['entry'] === true && $entry === 'compatible',
                'exit' => $segment['exit'] === true && $exit === 'compatible',
            ];
        }

        return $this->search->distance($checked, $transitions, $start, $finish, $starts, $finishes);
    }

    /** @param list<SyntheticEvidenceRecord> $records */
    private function grade(array $records, string $axis, bool $reverse, DateTimeImmutable $asOf, int $uphill, int $downhill, int $cross): ?bool
    {
        $facts = [];
        foreach ($records as $record) {
            $fact = $record->evidence;
            // Grade-envelope history selection is not agreed. Reject ambiguity
            // rather than choosing a favourable record or reviving an ancestor.
            if (isset($facts[$fact->attribute]) || $record->supersedes !== null
                || !$record->independentlyReviewedAt($asOf) || $record->withdrawnAt($asOf) || $record->disputedAt($asOf)) {
                return null;
            }
            $facts[$fact->attribute] = $fact;
        }

        return $this->grades->assess(
            $axis, $reverse, $facts['minimum-longitudinal-grade'] ?? null,
            $facts['maximum-longitudinal-grade'] ?? null, $facts['cross-grade'] ?? null,
            $asOf, $uphill, $downhill, $cross,
        );
    }
}
