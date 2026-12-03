<?php

declare(strict_types=1);

namespace App\Tests\Support\Pilot;

use DateTimeImmutable;
use InvalidArgumentException;

/** A fictional numeric fact only. Never persisted or used by the application. */
final readonly class SyntheticNumericEvidence
{
    public function __construct(
        public string $target,
        public string $attribute,
        public string $unit,
        public ?int $value,
        public ?int $lower,
        public ?int $upper,
        public bool $completeExtent,
        public ?string $method,
        public DateTimeImmutable $observedAt,
        public DateTimeImmutable $recordedAt,
        public ?DateTimeImmutable $reviewedAt,
        public DateTimeImmutable $expiresAt,
        public bool $independentReview,
    ) {
        $expectedUnit = match ($attribute) {
            'minimum-width', 'kerb-height' => 'mm',
            'minimum-longitudinal-grade', 'maximum-longitudinal-grade', 'cross-grade' => 'percent-tenths',
            default => throw new InvalidArgumentException('Unknown fictional attribute.'),
        };
        if (!str_starts_with($target, 'fixture:') || $target === 'fixture:' || $unit !== $expectedUnit
            || $recordedAt < $observedAt || $expiresAt <= $observedAt
            || ($reviewedAt !== null && $reviewedAt < $recordedAt)
            || ($independentReview && $reviewedAt === null)) {
            throw new InvalidArgumentException('Invalid fictional measurement provenance.');
        }
        if (($lower === null) !== ($upper === null)
            || ($value === null && $lower !== null)
            || ($lower !== null && ($lower > $value || $upper < $value))) {
            throw new InvalidArgumentException('Invalid fictional uncertainty interval.');
        }
        foreach ([$value, $lower, $upper] as $number) {
            if ($number !== null && ($unit === 'mm' ? ($number < 0 || $number > 100000) : ($number < -1000 || $number > 1000))) {
                throw new InvalidArgumentException('Fictional measurement is outside its numeric bounds.');
            }
        }
    }
}
