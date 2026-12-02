<?php

declare(strict_types=1);

namespace App\Service\Routing;

use App\DTO\Routing\ArcAssessment;
use App\DTO\Routing\MobilityProfile;
use App\DTO\Routing\Traversal;
use App\Enum\Routing\Constraint;
use App\Enum\Routing\UnknownPolicy;

final class TraversalPolicy
{
    public const int REVISION = 1;

    public function assess(Traversal $arc, MobilityProfile $profile, UnknownPolicy $mode): ArcAssessment
    {
        $blocked = [];
        $unknown = [];
        foreach ($arc->checks as $key => $evidence) {
            if ($evidence->constraint === Constraint::Wheelchair && !$profile->wheelchair) {
                continue;
            }

            // Do not let a positive report override an explicit archived limitation.
            if ($evidence->archivedValue !== null && !$profile->permits($evidence->constraint, $evidence->archivedValue)) {
                $blocked[$key] = 'archived-restriction';
                continue;
            }
            if ($evidence->requiresReview) {
                $blocked[$key] = 'review-required';
                continue;
            }
            $values = array_values(array_unique($evidence->reviewedValues, SORT_REGULAR));
            if (count($values) > 1 || ($values !== [] && $evidence->archivedValue !== null && $values[0] !== $evidence->archivedValue)) {
                $blocked[$key] = 'conflict';
                continue;
            }
            if ($values !== []) {
                if (!$profile->permits($evidence->constraint, $values[0])) {
                    $blocked[$key] = 'constraint-violation';
                }
                continue;
            }

            $unknown[$key] = $evidence->expired ? 'expired' : ($evidence->archivedValue !== null ? 'archive-only' : 'missing');
        }

        return new ArcAssessment(
            $blocked === [] && ($mode === UnknownPolicy::Exploratory || $unknown === []),
            $unknown,
            $blocked,
        );
    }
}
