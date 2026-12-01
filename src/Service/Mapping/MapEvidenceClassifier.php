<?php

declare(strict_types=1);

namespace App\Service\Mapping;

final class MapEvidenceClassifier
{
    /**
     * Raw OSM flags are screening signals, never verified compatibility.
     *
     * @param array<string, string> $tags
     * @return array{state: string, reason: string}
     */
    public function classify(string $category, array $tags, string $profile): array
    {
        $foot = strtolower(trim($tags['foot'] ?? $tags['access'] ?? ''));
        if (in_array($foot, ['no', 'private', 'customers', 'destination', 'delivery', 'agricultural', 'forestry', 'military', 'permit'], true)) {
            return ['state' => 'reported', 'reason' => 'restricted'];
        }

        // Even a road-context object can carry an explicit access limitation.
        // Without one, its geometry is only context, never a verified sidewalk.
        if ($category === 'road_context') {
            return ['state' => 'context', 'reason' => 'road'];
        }

        $wheelchair = strtolower(trim($tags['wheelchair'] ?? ''));
        $wheelchairValues = array_map('trim', explode(';', $wheelchair));
        if (in_array('yes', $wheelchairValues, true) && in_array('no', $wheelchairValues, true)) {
            return ['state' => 'review', 'reason' => 'mixed-wheelchair'];
        }
        if ($profile !== 'overview' && ($tags['highway'] ?? null) === 'steps') {
            return ['state' => 'reported', 'reason' => 'steps'];
        }
        if ($profile === 'wheelchair' && $wheelchair === 'no') {
            return ['state' => 'reported', 'reason' => 'wheelchair-no'];
        }
        if ($profile === 'wheelchair' && $wheelchair === 'limited') {
            return ['state' => 'review', 'reason' => 'wheelchair-limited'];
        }

        return ['state' => 'unknown', 'reason' => 'unassessed'];
    }
}
