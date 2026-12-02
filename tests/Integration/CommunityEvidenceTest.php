<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\DTO\Community\ObservationInput;
use App\DTO\Community\ReviewInput;
use App\Repository\Community\ObservationRepository;
use App\Repository\Community\ReportTargetRepository;
use App\Security\CommunityUserProvider;
use App\Service\Community\AccountProvisioner;
use App\Service\Community\ObservationPresenter;
use App\Service\Community\ObservationService;
use App\Service\Community\PhotoSanitizer;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class CommunityEvidenceTest extends KernelTestCase
{
    public function testIndependentEvidenceLifecycleAndMediaPrivacy(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $db = $container->get(Connection::class);
        $db->beginTransaction();
        $path = tempnam(sys_get_temp_dir(), 'oa-evidence-');

        try {
            $accounts = $container->get(AccountProvisioner::class);
            $provider = $container->get(CommunityUserProvider::class);
            $suffix = bin2hex(random_bytes(5));
            foreach (['contributor-'.$suffix => false, 'second-'.$suffix => false, 'moderator-'.$suffix => true] as $handle => $moderator) {
                $accounts->create($handle, 'synthetic-only-password', $moderator);
            }
            $author = $provider->loadUserByIdentifier('contributor-'.$suffix);
            $second = $provider->loadUserByIdentifier('second-'.$suffix);
            $moderator = $provider->loadUserByIdentifier('moderator-'.$suffix);
            $targets = $container->get(ReportTargetRepository::class);
            $target = $targets->find('n3138127430');
            self::assertNotNull($target);
            self::assertNull($targets->find('w1548346576-0'));
            self::assertNull($targets->find('n9999999999999999999'));

            $service = $container->get(ObservationService::class);
            $repository = $container->get(ObservationRepository::class);
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $parameters = [
                'request_key' => bin2hex(random_bytes(16)),
                'attribute' => 'kerb-height',
                'value' => '15',
                'observed_at' => $now->modify('-10 minutes')->format('Y-m-d\TH:i'),
            ];
            $input = ObservationInput::fromParameters($parameters, 'point', $now);
            imagepng(imagecreatetruecolor(100, 100), $path);
            $photo = $container->get(PhotoSanitizer::class)->sanitize(new UploadedFile($path, 'synthetic.png', 'image/png', test: true));
            $id = $service->submit($author, $target, $input, $photo);
            self::assertSame($id, $service->submit($author, $target, $input, $photo));
            self::assertSame('pending', $repository->find($id)['status']);
            self::assertNull($repository->publicPhoto($id));
            self::assertSame($photo->sha256, $repository->privatePhoto($id)->sha256);
            self::assertSame([], $repository->approved($target));

            $this->assertRejected(fn () => $service->submit($author, $target, ObservationInput::fromParameters(array_replace($parameters, ['value' => '16']), 'point', $now), $photo), InvalidArgumentException::class);
            $approve = ReviewInput::fromParameters(['outcome' => 'approved', 'reason' => 'reviewed']);
            $this->assertRejected(fn () => $service->review($author, $id, $approve), AccessDeniedException::class);
            $this->assertRejected(fn () => $service->review($moderator, $id, ReviewInput::fromParameters([
                'outcome' => 'approved', 'reason' => 'reviewed', 'photo_visibility' => 'redacted',
                'privacy_reviewed' => 'yes', 'masks' => '90,90,20,20',
            ])), InvalidArgumentException::class);
            self::assertSame('pending', $repository->find($id)['status']);
            $service->review($moderator, $id, ReviewInput::fromParameters([
                'outcome' => 'approved', 'reason' => 'reviewed', 'photo_visibility' => 'redacted',
                'privacy_reviewed' => 'yes', 'masks' => '30,30,40,40',
            ]));
            self::assertSame('current', $repository->find($id)['evidence_state']);
            self::assertNotNull($repository->publicPhoto($id));
            self::assertSame($photo->sha256, $repository->privatePhoto($id)->sha256);
            $this->assertRejected(fn () => $service->review($moderator, $id, $approve), InvalidArgumentException::class);

            $other = $service->submit($second, $target, ObservationInput::fromParameters(array_replace($parameters, [
                'request_key' => bin2hex(random_bytes(16)), 'value' => '40',
            ]), 'point', $now));
            $service->review($moderator, $other, $approve);
            self::assertSame('conflict', $repository->find($id)['evidence_state']);
            self::assertSame('conflict', $repository->find($other)['evidence_state']);

            $correctionParams = array_replace($parameters, [
                'request_key' => bin2hex(random_bytes(16)), 'value' => '40', 'supersedes' => $id,
            ]);
            $correctionInput = ObservationInput::fromParameters($correctionParams, 'point', $now);
            $this->assertRejected(fn () => $service->submit($second, $target, $correctionInput), InvalidArgumentException::class);
            $correction = $service->submit($author, $target, $correctionInput);
            self::assertSame('conflict', $repository->find($id)['evidence_state']);
            $this->assertRejected(fn () => $service->submit($author, $target, ObservationInput::fromParameters(array_replace($correctionParams, ['request_key' => bin2hex(random_bytes(16))]), 'point', $now)), InvalidArgumentException::class);
            $service->review($moderator, $correction, ReviewInput::fromParameters(['outcome' => 'rejected', 'reason' => 'insufficient']));
            self::assertSame('conflict', $repository->find($id)['evidence_state']);

            $replacement = $service->submit($author, $target, ObservationInput::fromParameters(array_replace($correctionParams, ['request_key' => bin2hex(random_bytes(16))]), 'point', $now));
            $service->review($moderator, $replacement, $approve);
            self::assertSame('superseded', $repository->find($id)['evidence_state']);
            self::assertSame(15, (int) $repository->find($id)['value_int']);
            self::assertSame('current', $repository->find($other)['evidence_state']);
            self::assertSame('current', $repository->find($replacement)['evidence_state']);

            $stale = $service->submit($author, $target, ObservationInput::fromParameters([
                'request_key' => bin2hex(random_bytes(16)), 'attribute' => 'obstruction',
                'value' => 'present', 'observed_at' => $now->modify('-2 days')->format('Y-m-d\TH:i'),
            ], 'point', $now));
            $service->review($moderator, $stale, $approve);
            self::assertSame('stale', $repository->find($stale)['evidence_state']);
            self::assertSame('present', $repository->find($stale)['value_code']);

            $own = $service->submit($moderator, $target, ObservationInput::fromParameters(array_replace($parameters, ['request_key' => bin2hex(random_bytes(16))]), 'point', $now));
            $this->assertRejected(fn () => $service->review($moderator, $own, $approve), AccessDeniedException::class);
            self::assertSame('pending', $repository->find($own)['status']);

            $public = $container->get(ObservationPresenter::class)->present($repository->find($replacement));
            self::assertSame(40, $public['value']);
            self::assertFalse($public['field_verified']);
            self::assertSame($id, $public['supersedes_id']);
            foreach (['author_id', 'reviewer_id', 'handle', 'request_key', 'password_hash', 'has_private_photo'] as $private) {
                self::assertArrayNotHasKey($private, $public);
            }
        } finally {
            unlink($path);
            $db->rollBack();
        }
    }

    private function assertRejected(callable $action, string $type): void
    {
        try {
            $action();
            self::fail('Expected '.$type);
        } catch (\Throwable $exception) {
            self::assertInstanceOf($type, $exception);
        }
    }
}
