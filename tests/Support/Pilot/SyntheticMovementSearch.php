<?php

declare(strict_types=1);

namespace App\Tests\Support\Pilot;

use InvalidArgumentException;

/**
 * Test-only feasibility experiment for ADR 0007.
 *
 * Inputs are pre-assessed fictional flags, not measurements or field evidence.
 * This intentionally has no dependency on Symfony services, real map data or
 * the existing routing policy. A null flag means unknown, never permitted.
 */
final class SyntheticMovementSearch
{
    /**
     * @param array<string, array{from: string, to: string, mm: int, segment: ?bool, entry: ?bool, exit: ?bool}> $segments
     * @param array<string, array<string, ?bool>> $transitions Incoming ID => outgoing ID => permission.
     * @param list<string> $startApproaches Explicitly permitted departure segment IDs.
     * @param list<string> $finishApproaches Explicitly permitted arrival segment IDs.
     */
    public function distance(
        array $segments,
        array $transitions,
        string $start,
        string $finish,
        array $startApproaches,
        array $finishApproaches,
    ): ?int {
        if (count($segments) > 32) {
            throw new InvalidArgumentException('Synthetic experiment exceeds its fixture bound.');
        }

        foreach ($segments as $segment) {
            if ($segment['from'] === $segment['to'] || $segment['mm'] < 1 || $segment['mm'] > 100000000) {
                throw new InvalidArgumentException('Invalid fictional segment.');
            }
        }
        foreach ($transitions as $incoming => $outgoing) {
            foreach ($outgoing as $id => $permission) {
                if (!isset($segments[$incoming], $segments[$id])
                    || $segments[$incoming]['to'] !== $segments[$id]['from']) {
                    throw new InvalidArgumentException('Transition has no exact shared endpoint.');
                }
            }
        }
        foreach ($startApproaches as $id) {
            if (!isset($segments[$id]) || $segments[$id]['from'] !== $start) {
                throw new InvalidArgumentException('Invalid fictional start approach.');
            }
        }
        foreach ($finishApproaches as $id) {
            if (!isset($segments[$id]) || $segments[$id]['to'] !== $finish) {
                throw new InvalidArgumentException('Invalid fictional finish approach.');
            }
        }

        if ($start === $finish) {
            return null; // No non-trivial route requested.
        }

        // State is the most recently traversed segment, not the junction.
        // Small bounded fixtures need only a linear minimum selection.
        $distance = [];
        $settled = [];
        foreach ($startApproaches as $id) {
            if ($this->permitted($segments[$id])) {
                $distance[$id] = $segments[$id]['mm'];
            }
        }

        while (true) {
            $next = null;
            foreach ($distance as $id => $cost) {
                if (!isset($settled[$id]) && ($next === null || $cost < $distance[$next])) {
                    $next = $id;
                }
            }
            if ($next === null) {
                return null;
            }
            if (in_array($next, $finishApproaches, true)) {
                return $distance[$next];
            }
            $settled[$next] = true;

            foreach ($transitions[$next] ?? [] as $id => $permission) {
                if ($permission !== true || isset($settled[$id]) || !$this->permitted($segments[$id])) {
                    continue;
                }
                // The transition contributes no invented physical length.
                $candidate = $distance[$next] + $segments[$id]['mm'];
                if (!isset($distance[$id]) || $candidate < $distance[$id]) {
                    $distance[$id] = $candidate;
                }
            }
        }
    }

    /** @param array{segment: ?bool, entry: ?bool, exit: ?bool} $segment */
    private function permitted(array $segment): bool
    {
        return $segment['segment'] === true && $segment['entry'] === true && $segment['exit'] === true;
    }
}
