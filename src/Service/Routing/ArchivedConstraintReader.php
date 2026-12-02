<?php

declare(strict_types=1);

namespace App\Service\Routing;

use App\Enum\Routing\Constraint;

final class ArchivedConstraintReader
{
    /** @param array<string,string> $tags @return array{value: int|string|null, review: bool} */
    public function read(Constraint $constraint, array $tags, bool $reverse = false): array
    {
        $value = null;
        $review = false;
        switch ($constraint) {
            case Constraint::Access:
                // Foot-specific access overrides general access, but conditional
                // restrictions cannot be evaluated from this archived snapshot.
                $raw = $this->tag($tags, 'foot') ?? $this->tag($tags, 'access');
                $value = match ($raw) {
                    'yes', 'designated', 'permissive', 'official' => 'allowed',
                    'no', 'private', 'customers', 'destination', 'delivery', 'agricultural', 'forestry', 'military', 'permit' => 'forbidden',
                    default => null,
                };
                $review = ($raw !== null && $value === null)
                    || isset($tags['foot:conditional']) || isset($tags['access:conditional']);
                break;
            case Constraint::Direction:
                $raw = $this->tag($tags, 'oneway:foot');
                $value = match ($raw) {
                    'yes', '1', 'true' => $reverse ? 'forbidden' : 'allowed',
                    '-1', 'reverse' => $reverse ? 'allowed' : 'forbidden',
                    'no', '0', 'false' => 'allowed',
                    default => null,
                };
                // Generic one-way on paths can be ambiguous for pedestrians.
                $generic = $this->tag($tags, 'oneway');
                $review = ($raw !== null && $value === null)
                    || ($raw === null && $generic !== null && !in_array($generic, ['no', '0', 'false'], true));
                break;
            case Constraint::Wheelchair:
                $raw = $this->tag($tags, 'wheelchair');
                $value = match ($raw) {
                    'yes', 'designated' => 'allowed',
                    'no' => 'forbidden',
                    default => null,
                };
                $review = $raw !== null && $value === null;
                break;
            case Constraint::Barrier:
                $raw = $this->tag($tags, 'barrier');
                $value = match ($raw) {
                    'no' => 'clear',
                    'wall', 'fence' => 'blocked',
                    default => null,
                };
                // Gates, bollards and other barriers need a physical assessment.
                $review = $raw !== null && $value === null;
                break;
            case Constraint::Width:
            case Constraint::KerbHeight:
                $value = $this->millimetres($this->tag($tags, $constraint === Constraint::Width ? 'width' : 'kerb:height'));
                break;
            case Constraint::Incline:
                $raw = $this->tag($tags, 'incline');
                if ($raw !== null && preg_match('/\A([+-]?)([0-9]{1,3})(?:\.([0-9]))?%\z/D', $raw, $m)) {
                    $value = ((int) $m[2] * 10 + (int) ($m[3] ?? 0)) * ($m[1] === '-' ? -1 : 1);
                    $value *= $reverse ? -1 : 1;
                }
                // Words such as up/down or angles do not establish numeric grade.
                break;
            case Constraint::Surface:
                $value = match ($this->tag($tags, 'surface')) {
                    'paved', 'asphalt', 'concrete', 'paving_stones', 'tiles', 'concrete:plates' => 'paved',
                    'gravel', 'fine_gravel', 'compacted', 'pebblestone' => 'gravel',
                    'ground', 'dirt', 'earth', 'grass', 'mud', 'sand' => 'ground',
                    'sett', 'cobblestone', 'unhewn_cobblestone' => 'other',
                    default => null,
                };
                break;
            case Constraint::Steps:
                $raw = $this->tag($tags, 'step_count');
                if ($raw !== null && preg_match('/\A[0-9]{1,4}\z/D', $raw)) {
                    $value = (int) $raw;
                }
                if (($tags['highway'] ?? null) === 'steps' && ($value === null || $value === 0 || !$constraint->accepts($value))) {
                    // A lower bound only, sufficient to reject a zero-step profile.
                    $review = $value !== null;
                    $value = 1;
                }
                break;
            case Constraint::Obstruction:
                // No live clearance is inferred from absence of an OSM tag.
                break;
        }

        if ($value !== null && !$constraint->accepts($value)) {
            return ['value' => null, 'review' => true];
        }
        return ['value' => $value, 'review' => $review];
    }

    private function tag(array $tags, string $key): ?string
    {
        $value = strtolower(trim($tags[$key] ?? ''));
        return $value === '' ? null : $value;
    }

    private function millimetres(?string $value): ?int
    {
        // OSM bare values are metres. Do not silently convert ambiguous units,
        // approximate values, lists or fractional millimetres.
        if ($value === null || !preg_match('/\A([0-9]{1,3})(?:\.([0-9]{1,3}))?(?:\s*m)?\z/D', $value, $m)) {
            return null;
        }
        return (int) $m[1] * 1000 + (int) str_pad($m[2] ?? '', 3, '0', STR_PAD_RIGHT);
    }
}
