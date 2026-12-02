<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mapping;

use App\Service\Mapping\MapEvidenceClassifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MapEvidenceClassifierTest extends TestCase
{
    #[DataProvider('cases')]
    public function testRawTagsAreNotPromotedToVerifiedCompatibility(string $category, array $tags, string $profile, string $state, string $reason): void
    {
        self::assertSame(['state' => $state, 'reason' => $reason], (new MapEvidenceClassifier())->classify($category, $tags, $profile));
    }

    public static function cases(): iterable
    {
        yield ['pedestrian', [], 'wheelchair', 'unknown', 'unassessed'];
        yield ['pedestrian', ['wheelchair' => 'yes', 'width' => '1.5'], 'wheelchair', 'unknown', 'unassessed'];
        yield ['pedestrian', ['highway' => 'steps', 'ramp:wheelchair' => 'yes'], 'step-free', 'reported', 'steps'];
        yield ['pedestrian', ['highway' => 'steps'], 'overview', 'unknown', 'unassessed'];
        yield ['pedestrian', ['wheelchair' => 'no'], 'wheelchair', 'reported', 'wheelchair-no'];
        yield ['pedestrian', ['wheelchair' => 'limited'], 'wheelchair', 'review', 'wheelchair-limited'];
        yield ['pedestrian', ['wheelchair' => 'yes; no'], 'overview', 'review', 'mixed-wheelchair'];
        yield ['road_context', ['sidewalk' => 'both', 'wheelchair' => 'yes'], 'wheelchair', 'context', 'road'];
        yield ['pedestrian', ['foot' => 'private'], 'overview', 'reported', 'restricted'];
        yield ['pedestrian', ['access' => 'private', 'foot' => 'yes'], 'overview', 'unknown', 'unassessed'];
        yield ['point', ['kerb' => 'lowered'], 'wheelchair', 'unknown', 'unassessed'];

        foreach (['overview', 'step-free', 'wheelchair'] as $profile) {
            yield ['point', ['access' => 'customers', 'wheelchair' => 'yes'], $profile, 'reported', 'restricted'];
            yield ['pedestrian', ['access' => 'destination'], $profile, 'reported', 'restricted'];
            yield ['pedestrian', ['foot' => 'delivery'], $profile, 'reported', 'restricted'];
            yield ['pedestrian', ['access' => 'customers', 'foot' => 'yes'], $profile, 'unknown', 'unassessed'];
            yield ['pedestrian', ['access' => 'permissive'], $profile, 'unknown', 'unassessed'];
            yield ['road_context', ['highway' => 'service', 'access' => 'customers'], $profile, 'reported', 'restricted'];
            yield ['road_context', ['highway' => 'cycleway', 'foot' => 'no'], $profile, 'reported', 'restricted'];
            yield ['road_context', ['access' => 'private', 'foot' => 'yes'], $profile, 'context', 'road'];
            yield ['road_context', ['access' => 'permissive'], $profile, 'context', 'road'];
            yield ['pedestrian', ['access' => 'private', 'wheelchair' => 'yes;no'], $profile, 'reported', 'restricted'];
        }
    }
}
