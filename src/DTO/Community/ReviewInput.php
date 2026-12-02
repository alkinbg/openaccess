<?php

declare(strict_types=1);

namespace App\DTO\Community;

use InvalidArgumentException;

final readonly class ReviewInput
{
    private function __construct(
        public string $outcome,
        public string $reason,
        public bool $publishPhoto,
        public string $masks,
    ) {
    }

    public static function fromParameters(array $parameters): self
    {
        $outcome = $parameters['outcome'] ?? null;
        $reason = $parameters['reason'] ?? null;
        $visibility = $parameters['photo_visibility'] ?? 'withheld';
        $masks = $parameters['masks'] ?? '';
        if (!is_string($masks) || strlen($masks) > 1024 || !in_array($visibility, ['withheld', 'redacted'], true)) {
            throw new InvalidArgumentException('community.error.review');
        }
        if ($outcome === 'approved' && $reason === 'reviewed') {
            if ($visibility === 'redacted' && ($parameters['privacy_reviewed'] ?? null) !== 'yes') {
                throw new InvalidArgumentException('community.error.privacy');
            }
            if ($visibility === 'withheld' && trim($masks) !== '') {
                throw new InvalidArgumentException('community.error.masks');
            }

            return new self($outcome, $reason, $visibility === 'redacted', $masks);
        }
        if ($outcome === 'rejected' && in_array($reason, ['insufficient', 'privacy', 'duplicate', 'invalid'], true)
            && $visibility === 'withheld' && trim($masks) === '') {
            return new self($outcome, $reason, false, '');
        }

        throw new InvalidArgumentException('community.error.review');
    }
}
