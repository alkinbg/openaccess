<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Controller\RoutingLabController;
use App\Service\Routing\DijkstraRouter;
use App\Service\Routing\SyntheticRoutingLab;
use App\Service\Routing\TraversalPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class RoutingLabTest extends WebTestCase
{
    public function testLocalizedExperimentAndExplicitUnknownCoverage(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/bg/lab/routing?scenario=unknown-only&profile=wheelchair&mode=exploratory&unexpected=discard');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="bg"]');
        self::assertSelectorExists('#routing-result[data-status="candidate"]');
        self::assertSelectorExists('[data-unknown-mm="20000"]');
        self::assertSelectorTextContains('#routing-result', 'Липсва задължително наблюдение');
        self::assertStringContainsString('no-store', $client->getResponse()->headers->get('Cache-Control'));
        $link = $crawler->filter('.languages a[hreflang="en"]')->link();
        self::assertStringNotContainsString('unexpected=', $link->getUri());
        $client->click($link);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="en"]');
        self::assertSelectorExists('[data-unknown-mm="20000"]');
        self::assertSelectorTextContains('#routing-result', 'Required evidence missing');
        $client->request('GET', '/lab/routing?scenario=unknown-only&mode=strict');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#routing-result[data-status="no-route"]');
        self::assertSelectorNotExists('[data-millimetres]');
    }

    #[DataProvider('invalidSelections')]
    public function testUnknownOrNonScalarSelectionsAreRejected(string $query): void
    {
        $client = self::createClient();
        $client->request('GET', '/lab/routing?'.$query);
        self::assertResponseStatusCodeSame(400);
    }

    public static function invalidSelections(): iterable
    {
        yield ['scenario[]=detour'];
        yield ['scenario=n3138127430'];
        yield ['profile=arbitrary'];
        yield ['mode=guaranteed-safe'];
        yield ['mode[]=strict'];
    }

    public function testNoLiveRouteApiExists(): void
    {
        $client = self::createClient();
        $client->request('POST', '/api/v1/routes', [], [], ['CONTENT_TYPE' => 'application/json'], '{"from":"n3138127430","to":"n123"}');
        self::assertResponseStatusCodeSame(404);
    }

    public function testProductionCannotRenderTheRoutingLab(): void
    {
        $this->expectException(NotFoundHttpException::class);
        (new RoutingLabController())->experiment(Request::create('/lab/routing'), new SyntheticRoutingLab(), new DijkstraRouter(new TraversalPolicy()), 'prod');
    }
}
