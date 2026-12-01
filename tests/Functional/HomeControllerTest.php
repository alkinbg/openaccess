<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HomeControllerTest extends WebTestCase
{
    public function testHomePageIdentifiesDevelopmentPreview(): void
    {
        $client = self::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Everyone deserves a way.');
        self::assertSelectorTextContains('main', 'Live maps and navigation are not yet available.');
        self::assertSelectorExists('a[href="/preview/map"]');
    }
}
