<?php

declare(strict_types=1);

namespace App\Enum\Community;

use InvalidArgumentException;

enum ObservationAttribute: string
{
    case Width = 'width';
    case KerbHeight = 'kerb-height';
    case Incline = 'incline';
    case Steps = 'steps';
    case Surface = 'surface';
    case Ramp = 'ramp';
    case Obstruction = 'obstruction';

    public function appliesTo(string $category): bool
    {
        return match ($this) {
            self::Width, self::Incline, self::Steps, self::Surface => $category === 'pedestrian',
            self::KerbHeight => $category === 'point',
            self::Ramp, self::Obstruction => in_array($category, ['pedestrian', 'point'], true),
        };
    }

    public function unit(): string
    {
        return match ($this) {
            self::Width, self::KerbHeight => 'mm',
            self::Incline => 'percent',
            self::Steps => 'count',
            default => 'code',
        };
    }

    public function method(): string
    {
        return match ($this) {
            self::Width, self::KerbHeight, self::Incline, self::Steps => 'measurement',
            default => 'observation',
        };
    }

    public function lifetimeDays(): int
    {
        return $this === self::Obstruction ? 1 : 180;
    }

    /** @return array{int|null, string|null} */
    public function parse(string $value): array
    {
        if ($this === self::Incline) {
            if (!preg_match('/\A(-?)([0-9]{1,3})(?:\.([0-9]))?\z/D', $value, $parts)) {
                throw new InvalidArgumentException('community.error.value');
            }
            $number = ((int) $parts[2] * 10 + (int) ($parts[3] ?? '0')) * ($parts[1] === '-' ? -1 : 1);
            if ($number < -1000 || $number > 1000) {
                throw new InvalidArgumentException('community.error.value');
            }
            return [$number, null];
        }

        if (in_array($this, [self::Width, self::KerbHeight, self::Steps], true)) {
            if (!preg_match('/\A[0-9]{1,6}\z/D', $value)) {
                throw new InvalidArgumentException('community.error.value');
            }
            $number = (int) $value;
            $min = $this === self::Width ? 1 : 0;
            $max = $this === self::Width ? 100000 : 1000;
            if ($number < $min || $number > $max) {
                throw new InvalidArgumentException('community.error.value');
            }
            return [$number, null];
        }

        $allowed = $this === self::Surface ? ['paved', 'gravel', 'ground', 'other'] : ['present', 'absent'];
        if (!in_array($value, $allowed, true)) {
            throw new InvalidArgumentException('community.error.value');
        }
        return [null, $value];
    }

    public function displayValue(?int $integer, ?string $code): int|float|string
    {
        if ($integer === null) {
            return (string) $code;
        }
        return $this === self::Incline ? $integer / 10 : $integer;
    }
}
