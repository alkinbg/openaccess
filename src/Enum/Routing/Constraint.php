<?php

declare(strict_types=1);

namespace App\Enum\Routing;

enum Constraint: string
{
    case Access = 'access';
    case Direction = 'direction';
    case Wheelchair = 'wheelchair';
    case Barrier = 'barrier';
    case Width = 'width';
    case Incline = 'incline';
    case KerbHeight = 'kerb-height';
    case Surface = 'surface';
    case Steps = 'steps';
    case Obstruction = 'obstruction';

    public function accepts(int|string $value): bool
    {
        return match ($this) {
            self::Access, self::Direction, self::Wheelchair => in_array($value, ['allowed', 'forbidden'], true),
            self::Barrier => in_array($value, ['clear', 'blocked'], true),
            self::Obstruction => in_array($value, ['present', 'absent'], true),
            self::Surface => in_array($value, ['paved', 'gravel', 'ground', 'other'], true),
            self::Width => is_int($value) && $value >= 1 && $value <= 100000,
            self::Incline => is_int($value) && abs($value) <= 1000,
            self::Steps, self::KerbHeight => is_int($value) && $value >= 0 && $value <= 1000,
        };
    }
}
