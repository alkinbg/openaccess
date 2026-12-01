<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class PostgisTest extends KernelTestCase
{
    public function testPostgisExtensionAndWgs84Geometry(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);

        self::assertNotEmpty($connection->fetchOne('SELECT PostGIS_Version()'));
        self::assertSame(4326, (int) $connection->fetchOne(
            'SELECT ST_SRID(ST_SetSRID(ST_MakePoint(25.95, 43.85), 4326))',
        ));
    }
}
