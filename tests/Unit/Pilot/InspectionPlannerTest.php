<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pilot;

use App\DTO\Routing\Traversal;
use App\Service\Pilot\InspectionPlanner;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InspectionPlannerTest extends TestCase
{
    public function testStratifiedWorklistDoesNotPrefillEvidenceAndIsIndependentOfInputOrder(): void
    {
        $archive = $this->archive();
        $planner = new InspectionPlanner();
        $plan = $planner->create($archive, 2);
        $archive['segments'] = array_reverse($archive['segments']);
        self::assertSame($plan, $planner->create($archive, 2));
        self::assertSame(7, $plan['inventory']['segments']);
        self::assertSame(6, $plan['sample']['segments']);
        self::assertSame(0, $plan['sample']['inspected_segments']);
        self::assertFalse($plan['field_verified']);
        self::assertFalse($plan['live_navigation_available']);
        self::assertFalse($plan['collection_authorized']);
        self::assertSame(['inventory' => 3, 'selected' => 2], $plan['strata']['steps-tag']);
        $steps = array_values(array_filter($plan['items'], static fn (array $item): bool => $item['stratum'] === 'steps-tag'));
        self::assertCount(2, array_unique(array_map(static fn (array $item): string => explode('-', $item['feature_id'])[0], $steps)));
        foreach ($plan['items'] as $item) {
            self::assertSame('not-inspected', $item['inspection_status']);
            self::assertCount(count(Traversal::CHECKS) + 1, $item['checks']);
            foreach ($item['checks'] as $check) {
                self::assertNull($check['value']);
                self::assertSame('not-inspected', $check['state']);
            }
            $direction = array_values(array_filter($item['checks'], static fn (array $check): bool => $check['constraint'] === 'direction'));
            self::assertSame(['forward', 'reverse'], array_column($direction, 'direction'));
            $kerbs = array_values(array_filter($item['checks'], static fn (array $check): bool => $check['constraint'] === 'kerb-height'));
            self::assertSame([$item['from_node'], $item['to_node']], array_column($kerbs, 'target_id'));
        }
        $serialized = json_encode($plan, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('SYNTHETIC_EDITOR_MARKER', $serialized);
        self::assertStringNotContainsString('password_hash', $serialized);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $plan['plan_sha256']);
        $hash = $plan['plan_sha256'];
        unset($plan['plan_sha256']);
        self::assertSame($hash, hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
    }

    public function testCurrentFormGapsAreNotReportedAsSupportedMeasurements(): void
    {
        $plan = (new InspectionPlanner())->create($this->archive());
        $item = array_values(array_filter($plan['items'], static fn (array $item): bool => $item['feature_id'] === 'w4-0'))[0];
        $byKey = [];
        foreach ($item['checks'] as $check) {
            $byKey[$check['scope'].':'.$check['constraint']] = $check;
        }
        self::assertSame('attribute-unavailable', $byKey['segment:access']['synthetic_form_support']);
        self::assertSame('attribute-unavailable', $byKey['segment:direction']['synthetic_form_support']);
        self::assertSame('available', $byKey['segment:width']['synthetic_form_support']);
        self::assertSame('available', $byKey['from:kerb-height']['synthetic_form_support']);
        self::assertSame('point-unavailable', $byKey['to:kerb-height']['synthetic_form_support']);
        self::assertSame('source-node-order', $byKey['segment:incline']['direction']);
        self::assertGreaterThan(0, $plan['sample']['entries_not_supported_by_synthetic_form']);
    }

    #[DataProvider('invalidPlans')]
    public function testInvalidOrCommunityBearingInventoryFailsClosed(string $case): void
    {
        $archive = $this->archive();
        $count = 6;
        switch ($case) {
            case 'community':
                $archive['observations'] = [['id' => 'private-test']];
                break;
            case 'duplicate':
                $archive['segments'][] = $archive['segments'][0];
                break;
            case 'fixture':
                $archive['snapshot']['source_license'] = 'synthetic';
                break;
            case 'empty':
                $archive['segments'] = [];
                break;
            case 'bad-distance':
                $archive['segments'][0]['metres'] = -1;
                break;
            case 'same-endpoint':
                $archive['segments'][0]['to_id'] = $archive['segments'][0]['from_id'];
                break;
            case 'limit':
                $count = 26;
                break;
        }
        $this->expectException(InvalidArgumentException::class);
        (new InspectionPlanner())->create($archive, $count);
    }

    public static function invalidPlans(): iterable
    {
        foreach (['community', 'duplicate', 'fixture', 'empty', 'bad-distance', 'same-endpoint', 'limit'] as $case) {
            yield $case => [$case];
        }
    }

    private function archive(): array
    {
        $segment = static fn (string $id, array $tags, array $fromTags = [], array $toTags = []): array => [
            'feature_id' => $id, 'from_id' => 'n1', 'to_id' => 'n2', 'metres' => 10,
            'tags' => json_encode((object) $tags, JSON_THROW_ON_ERROR),
            'from_tags' => json_encode((object) $fromTags, JSON_THROW_ON_ERROR),
            'to_tags' => json_encode((object) $toTags, JSON_THROW_ON_ERROR),
        ];

        return [
            'snapshot' => [
                'source_sha256' => str_repeat('a', 64), 'query_sha256' => str_repeat('b', 64),
                'source_base_at' => '2026-12-01T00:00:00Z', 'source_license' => 'ODbL-1.0',
                'attribution' => 'Synthetic test of archive planner',
            ],
            'observations' => [],
            'segments' => [
                $segment('w1-0', ['highway' => 'steps']),
                $segment('w1-1', ['highway' => 'steps']),
                $segment('w2-0', ['highway' => 'steps']),
                $segment('w3-0', ['highway' => 'footway', 'access' => 'private']),
                $segment('w4-0', ['highway' => 'footway'], ['kerb' => 'lowered']),
                $segment('w5-0', ['highway' => 'footway', 'width' => '1.2']),
                $segment('w6-0', ['highway' => 'footway', 'name' => 'SYNTHETIC_EDITOR_MARKER']),
            ],
        ];
    }
}
