<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Service\Community\AccountProvisioner;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CommunityFlowTest extends WebTestCase
{
    public function testAuthenticatedReportModerationAndCsrf(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $db = self::getContainer()->get(Connection::class);
        $db->beginTransaction();

        try {
            $suffix = bin2hex(random_bytes(5));
            $accounts = self::getContainer()->get(AccountProvisioner::class);
            $accounts->create('http-contributor-'.$suffix, 'synthetic-only-password');
            $accounts->create('http-moderator-'.$suffix, 'synthetic-only-password', true);

            $client->request('GET', '/bg/community/report/n3138127430');
            self::assertResponseRedirects();
            $this->login($client, 'http-contributor-'.$suffix, 'bg');
            $crawler = $client->request('GET', '/bg/community/report/n3138127430');
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('html[lang="bg"]');
            self::assertSelectorExists('input[name="_token"]');

            $client->request('POST', '/bg/community/report/n3138127430', [
                'request_key' => bin2hex(random_bytes(16)),
                'attribute' => 'kerb-height',
                'value' => '35',
                'observed_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-1 minute')->format('Y-m-d\TH:i'),
            ]);
            self::assertResponseStatusCodeSame(403);

            $crawler = $client->request('GET', '/bg/community/report/n3138127430');
            $client->submit($crawler->filter('form.community-form')->form([
                'attribute' => 'kerb-height',
                'value' => '35',
                'observed_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-1 minute')->format('Y-m-d\TH:i'),
            ]));
            self::assertResponseStatusCodeSame(303);
            $detail = $client->getResponse()->headers->get('Location');
            self::assertMatchesRegularExpression('~/bg/community/reports/[a-f0-9]{32}$~', $detail);
            $id = basename($detail);
            $client->followRedirect();
            self::assertSelectorExists('[data-evidence-state="pending"]');
            $client->request('GET', '/api/v1/reports/'.$id);
            self::assertResponseStatusCodeSame(404);
            $client->request('GET', '/bg/community/moderation');
            self::assertResponseStatusCodeSame(403);

            $this->logout($client, 'bg');
            $client->request('GET', $detail);
            self::assertResponseStatusCodeSame(404);
            $this->login($client, 'http-moderator-'.$suffix, 'en');
            $crawler = $client->request('GET', '/community/reports/'.$id);
            self::assertResponseIsSuccessful();
            $client->submit($crawler->filter('form.community-form')->form([
                'outcome' => 'approved',
                'reason' => 'reviewed',
            ]));
            self::assertResponseStatusCodeSame(303);
            $client->followRedirect();
            self::assertSelectorExists('[data-evidence-state="current"]');
            $this->logout($client, 'en');

            $client->request('GET', '/api/v1/reports/'.$id);
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('no-store', $client->getResponse()->headers->get('Cache-Control'));
            $public = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame(35, $public['value']);
            self::assertSame('mm', $public['unit']);
            self::assertFalse($public['field_verified']);
            self::assertArrayNotHasKey('author_id', $public);
            self::assertArrayNotHasKey('reviewer_id', $public);
            self::assertStringNotContainsString($suffix, (string) $client->getResponse()->getContent());

            $client->request('GET', '/bg/map?filter=point&feature=n3138127430');
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('#feature-details .community-evidence-section');
            self::assertSelectorTextContains('#feature-details .community-evidence-section', '35');
            self::assertTrue($db->isTransactionActive());
        } finally {
            $db->rollBack();
        }
    }

    public function testAuthenticatedSubmissionRateLimitConsumesInvalidAttempts(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $db = self::getContainer()->get(Connection::class);
        $db->beginTransaction();

        try {
            $handle = 'http-limited-'.bin2hex(random_bytes(5));
            self::getContainer()->get(AccountProvisioner::class)->create($handle, 'synthetic-only-password');
            $this->login($client, $handle, 'en');
            $path = '/community/report/n3138127430';
            $crawler = $client->request('GET', $path);
            $token = $crawler->filter('form.community-form input[name="_token"]')->attr('value');
            $before = (int) $db->fetchOne('SELECT COUNT(*) FROM community_observation');
            $parameters = [
                '_token' => $token,
                'request_key' => bin2hex(random_bytes(16)),
                'attribute' => 'kerb-height',
                'value' => '-1',
                'observed_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-1 minute')->format('Y-m-d\\TH:i'),
            ];
            for ($attempt = 0; $attempt < 12; ++$attempt) {
                $client->request('POST', $path, $parameters);
                self::assertResponseStatusCodeSame(422);
            }
            $client->request('POST', $path, $parameters);
            self::assertResponseStatusCodeSame(429);
            self::assertGreaterThan(0, (int) $client->getResponse()->headers->get('Retry-After'));
            self::assertSame($before, (int) $db->fetchOne('SELECT COUNT(*) FROM community_observation'));
        } finally {
            $db->rollBack();
        }
    }

    private function login(KernelBrowser $client, string $handle, string $locale): void
    {
        $prefix = $locale === 'bg' ? '/bg' : '';
        $crawler = $client->request('GET', $prefix.'/community/login');
        $client->submit($crawler->filter('form.community-form')->form([
            '_username' => $handle,
            '_password' => 'synthetic-only-password',
        ]));
        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertSelectorExists('form[action$="/community/logout"]');
    }

    private function logout(KernelBrowser $client, string $locale): void
    {
        $prefix = $locale === 'bg' ? '/bg' : '';
        $crawler = $client->request('GET', $prefix.'/community');
        $client->submit($crawler->filter('form[action$="/community/logout"]')->form());
        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertSelectorNotExists('form[action$="/community/logout"]');
    }
}
