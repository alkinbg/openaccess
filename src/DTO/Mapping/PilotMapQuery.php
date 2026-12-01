<?php

declare(strict_types=1);

namespace App\DTO\Mapping;

use App\Service\Mapping\PilotArea;
use InvalidArgumentException;

final readonly class PilotMapQuery
{
    public const array PROFILES = ['overview', 'step-free', 'wheelchair'];

    /** @param array{float, float, float, float} $bounds */
    private function __construct(public array $bounds, public string $profile)
    {
    }

    /** @param array<string, mixed> $query */
    public static function fromParameters(array $query): self
    {
        $profile = $query['profile'] ?? 'wheelchair';
        if (!is_string($profile) || !in_array($profile, self::PROFILES, true)) {
            throw new InvalidArgumentException('Unsupported mobility profile.');
        }

        $bounds = [PilotArea::WEST, PilotArea::SOUTH, PilotArea::EAST, PilotArea::NORTH];
        if (array_key_exists('bbox', $query)) {
            $raw = $query['bbox'];
            if (!is_string($raw) || strlen($raw) > 128) {
                throw new InvalidArgumentException('Invalid bounding box.');
            }
            $parts = explode(',', $raw);
            if (count($parts) !== 4) {
                throw new InvalidArgumentException('A bounding box requires west,south,east,north.');
            }
            foreach ($parts as $part) {
                if (!is_numeric($part) || !is_finite((float) $part)) {
                    throw new InvalidArgumentException('Invalid bounding box coordinate.');
                }
            }
            $bounds = array_map('floatval', $parts);
            [$west, $south, $east, $north] = $bounds;
            if ($west < PilotArea::WEST || $south < PilotArea::SOUTH
                || $east > PilotArea::EAST || $north > PilotArea::NORTH
                || $west >= $east || $south >= $north) {
                throw new InvalidArgumentException('Bounding box must be ordered and inside the pilot area.');
            }
        }

        return new self($bounds, $profile);
    }
}
