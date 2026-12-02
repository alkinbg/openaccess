<?php

declare(strict_types=1);

namespace App\DTO\Routing;

use App\Enum\Routing\Constraint;
use InvalidArgumentException;

final readonly class ConstraintEvidence
{
    /**
     * Reviewed values describe synthetic or publication-reviewed evidence, NOT
     * independent field verification. Archived OSM values may flag restrictions
     * but never satisfy a required positive constraint on their own.
     *
     * @param list<int|string> $reviewedValues Current, non-superseded observations.
     * @param list<string> $sources Source references without contributor identity.
     */
    public function __construct(
        public Constraint $constraint,
        public string $target,
        public int|string|null $archivedValue = null,
        public array $reviewedValues = [],
        public bool $expired = false,
        public bool $requiresReview = false,
        public array $sources = [],
    ) {
        if ($target === '' || ($archivedValue !== null && !$constraint->accepts($archivedValue))
            || !array_is_list($reviewedValues) || !array_is_list($sources)) {
            throw new InvalidArgumentException('Invalid constraint evidence.');
        }
        foreach ($reviewedValues as $value) {
            if ((!is_int($value) && !is_string($value)) || !$constraint->accepts($value)) {
                throw new InvalidArgumentException('Invalid reviewed constraint value.');
            }
        }
        foreach ($sources as $source) {
            if (!is_string($source) || $source === '') {
                throw new InvalidArgumentException('Invalid evidence source.');
            }
        }
    }
}
