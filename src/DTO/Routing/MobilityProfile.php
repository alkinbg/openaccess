<?php

declare(strict_types=1);

namespace App\DTO\Routing;

use App\Enum\Routing\Constraint;
use InvalidArgumentException;

final readonly class MobilityProfile
{
    /** @param non-empty-list<string> $surfaces */
    public function __construct(
        public int $minimumWidthMm,
        public int $maximumKerbMm,
        public int $maximumUphillTenths,
        public int $maximumDownhillTenths,
        public int $maximumSteps,
        public array $surfaces,
        public bool $wheelchair,
    ) {
        if ($minimumWidthMm < 1 || $minimumWidthMm > 100000
            || $maximumKerbMm < 0 || $maximumKerbMm > 1000
            || $maximumUphillTenths < 0 || $maximumUphillTenths > 1000
            || $maximumDownhillTenths < 0 || $maximumDownhillTenths > 1000
            || $maximumSteps < 0 || $maximumSteps > 1000
            || $surfaces === [] || !array_is_list($surfaces)
            || array_diff($surfaces, ['paved', 'gravel', 'ground', 'other']) !== []) {
            throw new InvalidArgumentException('Invalid experimental mobility constraints.');
        }
    }

    /** Test presets, not clinical advice or accessibility standards. */
    public static function named(string $name): self
    {
        return match ($name) {
            'wheelchair' => new self(900, 20, 60, 30, 0, ['paved'], true),
            'stroller' => new self(800, 40, 80, 80, 0, ['paved', 'gravel'], false),
            default => throw new InvalidArgumentException('Unknown test profile.'),
        };
    }

    public function permits(Constraint $constraint, int|string $value): bool
    {
        if (!$constraint->accepts($value)) {
            throw new InvalidArgumentException('Invalid canonical constraint value.');
        }

        return match ($constraint) {
            Constraint::Access, Constraint::Direction, Constraint::Wheelchair => $value === 'allowed',
            Constraint::Barrier => $value === 'clear',
            Constraint::Obstruction => $value === 'absent',
            Constraint::Width => $value >= $this->minimumWidthMm,
            Constraint::KerbHeight => $value <= $this->maximumKerbMm,
            Constraint::Incline => $value <= $this->maximumUphillTenths && $value >= -$this->maximumDownhillTenths,
            Constraint::Steps => $value <= $this->maximumSteps,
            Constraint::Surface => in_array($value, $this->surfaces, true),
        };
    }
}
