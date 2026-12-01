<?php

declare(strict_types=1);

namespace App\Service\Mapping;

final class PilotArea
{
    public const string KEY = 'ruse-centre-v1';
    public const float SOUTH = 43.844;
    public const float WEST = 25.948;
    public const float NORTH = 43.853;
    public const float EAST = 25.961;
    public const string QUERY = 'research/ruse-coverage.overpassql';

    public function contains(float $lat, float $lon): bool
    {
        return $lat >= self::SOUTH && $lat <= self::NORTH
            && $lon >= self::WEST && $lon <= self::EAST;
    }
}
