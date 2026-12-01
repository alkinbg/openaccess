<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PilotMapTest extends WebTestCase
{
    public function testRealArchivedApiContainsBoundedUnverifiedSourceFeatures(): void
    {
        $client = self::createClient();
        $client->request('GET', '/api/v1/map/features');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'application/geo+json');
        $data = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('FeatureCollection', $data['type']);
        self::assertSame([25.948, 43.844, 25.961, 43.853], $data['metadata']['query_bbox']);
        $this->assertGeometryExtent($data);
        $meta = $data['metadata'];
        self::assertSame('06c7fde49bba480081e2f98df52b7ec3efadf1c0faa5aa009e4941ddd9f32435', $meta['source_sha256']);
        self::assertSame('2026-11-30T21:26:17Z', $meta['source_base_at']);
        self::assertFalse($meta['field_verified']);
        self::assertFalse($meta['observation_dates_known']);
        self::assertFalse($meta['routing_available']);
        self::assertSame(1036, $meta['counts']['pedestrian']);
        self::assertSame(1075, $meta['counts']['road_context']);
        self::assertGreaterThanOrEqual(55, $meta['counts']['point']);
        self::assertCount(array_sum($meta['counts']), $data['features']);
        self::assertCount(count($data['features']), array_unique(array_column($data['features'], 'id')));
        foreach ($data['features'] as $feature) {
            self::assertContains($feature['properties']['state'], ['unknown', 'reported', 'review', 'context']);
            self::assertContains($feature['geometry']['type'], ['LineString', 'Point']);
            self::assertGreaterThan(0, (int) $feature['properties']['osm_id']);
        }

        $client->request('GET', '/api/v1/map/features?bbox=25.950,43.846,25.952,43.848&profile=overview');
        self::assertResponseIsSuccessful();
        $subset = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('overview', $subset['metadata']['profile']);
        self::assertLessThan(count($data['features']), count($subset['features']));
        self::assertGreaterThan(0, count($subset['features']));
        self::assertSame([25.95, 43.846, 25.952, 43.848], $subset['metadata']['query_bbox']);
        $this->assertGeometryExtent($subset);
    }

    private function assertGeometryExtent(array $collection): void
    {
        $longitudes = [];
        $latitudes = [];
        foreach ($collection['features'] as $feature) {
            $geometry = $feature['geometry'];
            $positions = $geometry['type'] === 'Point' ? [$geometry['coordinates']] : $geometry['coordinates'];
            foreach ($positions as [$lon, $lat]) {
                $longitudes[] = $lon;
                $latitudes[] = $lat;
            }
        }

        self::assertSame([
            min($longitudes),
            min($latitudes),
            max($longitudes),
            max($latitudes),
        ], $collection['bbox']);
    }

    public function testRealCustomerOnlyPointIsReportedAsRestrictedForEveryProfile(): void
    {
        $client = self::createClient();

        foreach (['overview', 'step-free', 'wheelchair'] as $profile) {
            $client->request('GET', '/api/v1/map/features?profile='.$profile);
            self::assertResponseIsSuccessful();
            $data = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $point = array_column($data['features'], 'properties', 'id')['n3138127430'];
            self::assertSame('customers', $point['tags']['access']);
            self::assertSame('yes', $point['tags']['wheelchair']);
            self::assertSame('reported', $point['state']);
            self::assertSame('restricted', $point['reason']);
        }
    }

    public function testRealRoadContextRetainsExplicitAccessRestrictions(): void
    {
        $client = self::createClient();

        foreach (['overview', 'step-free', 'wheelchair'] as $profile) {
            $client->request('GET', '/api/v1/map/features?profile='.$profile);
            self::assertResponseIsSuccessful();
            $data = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $customerOnlySegments = [];
            $footProhibitedSegments = [];
            foreach ($data['features'] as $feature) {
                $properties = $feature['properties'];
                if ($properties['category'] !== 'road_context') {
                    continue;
                }
                if ($properties['osm_id'] === '1548346576') {
                    $customerOnlySegments[] = $properties;
                    self::assertSame('customers', $properties['tags']['access']);
                    self::assertSame('reported', $properties['state']);
                    self::assertSame('restricted', $properties['reason']);
                }
                if (($properties['tags']['foot'] ?? null) === 'no') {
                    $footProhibitedSegments[] = $properties;
                    self::assertSame('reported', $properties['state']);
                    self::assertSame('restricted', $properties['reason']);
                }
            }

            self::assertNotEmpty($customerOnlySegments);
            self::assertNotEmpty($footProhibitedSegments);
        }
    }

    #[DataProvider('invalidQueries')]
    public function testInvalidQueriesAreRejected(string $query): void
    {
        $client = self::createClient();
        $client->request('GET', '/api/v1/map/features?'.$query);
        self::assertResponseStatusCodeSame(400);
        self::assertJsonStringEqualsJsonString('{"error":"invalid_map_query"}', (string) $client->getResponse()->getContent());
    }

    public static function invalidQueries(): iterable
    {
        yield ['bbox=0,0,180,90'];
        yield ['bbox=25.951,43.848,25.950,43.849'];
        yield ['bbox=25.95,43.85,INF,43.851'];
        yield ['bbox[]=25.95'];
        yield ['profile[]=wheelchair'];
        yield ['profile=guaranteed-safe'];
    }

    public function testLocaleSwitchPreservesOnlyValidatedMapState(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/map?profile=overview&filter=road_context&page=4&feature=n3138127430&unexpected=discard');
        self::assertResponseIsSuccessful();
        $originalItems = $crawler->filter('.pilot-results > li')->each(
            static fn ($item): string => (string) $item->attr('data-feature-id'),
        );
        self::assertCount(8, $originalItems);
        self::assertSelectorTextContains('#feature-details', 'n3138127430');

        $switch = $crawler->filter('.languages a[hreflang="bg"]')->link();
        self::assertStringNotContainsString('unexpected=', $switch->getUri());
        $crawler = $client->click($switch);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="bg"]');
        self::assertSelectorTextContains('.pilot-pagination-summary', 'страница 4');
        self::assertSelectorTextContains('#feature-details', 'n3138127430');
        self::assertSelectorExists('.pilot-profiles a[aria-current="true"][href*="profile=overview"]');
        self::assertSelectorExists('#evidence .pilot-tabs a[aria-current="true"][href*="filter=road_context"]');
        self::assertSame($originalItems, $crawler->filter('.pilot-results > li')->each(
            static fn ($item): string => (string) $item->attr('data-feature-id'),
        ));

        $crawler = $client->click($crawler->filter('.languages a[hreflang="en"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="en"]');
        self::assertSelectorTextContains('.pilot-pagination-summary', 'page 4');
        self::assertSelectorTextContains('#feature-details', 'n3138127430');
        self::assertSame($originalItems, $crawler->filter('.pilot-results > li')->each(
            static fn ($item): string => (string) $item->attr('data-feature-id'),
        ));
    }

    public function testLocalizedTextListAndDetailsWorkWithoutClientRendering(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/bg/map?filter=point&profile=step-free');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="bg"]');
        self::assertSelectorTextContains('h1', 'Карта на достъпността');
        self::assertSelectorTextContains('main', 'Датите на наблюденията са неизвестни');
        self::assertCount(8, $crawler->filter('.pilot-results > li'));
        $id = $crawler->filter('.pilot-results > li')->first()->attr('data-feature-id');
        $client->click($crawler->filter('.pilot-detail-link')->first()->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#feature-details', $id);
        self::assertSelectorExists('#feature-details a[href^="https://www.openstreetmap.org/node/"]');
        self::assertSelectorExists('#feature-details .pilot-attributes dt code');
    }
}
