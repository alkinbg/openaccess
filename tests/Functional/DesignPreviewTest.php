<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DesignPreviewTest extends WebTestCase
{
    #[DataProvider('pages')]
    public function testPreviewIsLocalizedAndDoesNotCollectData(string $url, string $locale, string $heading): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="'.$locale.'"]');
        self::assertSelectorTextContains('h1', $heading);
        self::assertCount(1, $crawler->filter('main'));
        self::assertCount(1, $crawler->filter('h1'));
        self::assertSelectorExists('a[href="#main"]');
        self::assertSelectorExists('meta[name="robots"][content="noindex"]');
        self::assertSelectorNotExists('form');
        self::assertSelectorNotExists('input[type="file"]');
        self::assertSelectorExists('nav.languages a[hreflang="en"]');
        self::assertSelectorExists('nav.languages a[hreflang="bg"]');
    }

    public static function pages(): iterable
    {
        yield ['/', 'en', 'Everyone deserves a way.'];
        yield ['/bg', 'bg', 'Всеки заслужава достъпен път.'];
        yield ['/preview/map', 'en', 'Explore accessibility'];
        yield ['/bg/preview/map', 'bg', 'Разгледайте достъпността'];
        yield ['/preview/route', 'en', 'Find a route that fits your needs'];
        yield ['/bg/preview/route', 'bg', 'Маршрут според вашите нужди'];
        yield ['/preview/report', 'en', 'Report an accessibility barrier'];
        yield ['/bg/preview/report', 'bg', 'Сигнал за препятствие'];
    }

    public function testTranslationCatalogsHaveIdenticalKeys(): void
    {
        $root = dirname(__DIR__, 2).'/translations/';
        $en = json_decode((string) file_get_contents($root.'messages.en.json'), true, flags: JSON_THROW_ON_ERROR);
        $bg = json_decode((string) file_get_contents($root.'messages.bg.json'), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(array_keys($en), array_keys($bg));
        foreach ($bg as $message) {
            self::assertNotSame('', trim($message));
        }
    }
}
