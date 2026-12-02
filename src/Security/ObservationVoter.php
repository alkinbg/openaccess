<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class ObservationVoter extends Voter
{
    public const string VIEW_PRIVATE = 'OBSERVATION_VIEW_PRIVATE';
    public const string REVIEW = 'OBSERVATION_REVIEW';
    public const string CORRECT = 'OBSERVATION_CORRECT';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW_PRIVATE, self::REVIEW, self::CORRECT], true)
            && is_array($subject) && isset($subject['author_id'], $subject['status'], $subject['evidence_state']);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $actor = $token->getUser();
        if (!$actor instanceof CommunityUser) {
            return false;
        }
        $owner = $actor->id === (int) $subject['author_id'];

        return match ($attribute) {
            self::VIEW_PRIVATE => $owner || $actor->isModerator(),
            self::REVIEW => $actor->isModerator() && !$owner && $subject['status'] === 'pending',
            self::CORRECT => $owner && $subject['status'] === 'approved' && $subject['evidence_state'] !== 'superseded',
        };
    }
}
