<?php

declare(strict_types=1);

namespace App\Service\Community;

use App\DTO\Community\ObservationInput;
use App\DTO\Community\ReportTarget;
use App\DTO\Community\ReviewInput;
use App\DTO\Community\SanitizedPhoto;
use App\Repository\Community\ObservationRepository;
use App\Security\CommunityUser;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class ObservationService
{
    public function __construct(
        private Connection $connection,
        private ObservationRepository $repository,
        private PhotoSanitizer $photos,
        private CommunityMode $mode,
    ) {
    }

    public function submit(CommunityUser $author, ReportTarget $target, ObservationInput $input, ?SanitizedPhoto $photo = null): string
    {
        if (!$this->mode->isEnabled() || !$input->attribute->appliesTo($target->category)) {
            throw new AccessDeniedException();
        }
        $fingerprint = hash('sha256', json_encode([
            $target->snapshotId, $target->featureId, $input->attribute->value,
            $input->valueInt, $input->valueCode, $input->observedAt->format(DATE_ATOM),
            $input->supersedesId, $photo?->sha256,
        ], JSON_THROW_ON_ERROR));

        return $this->connection->transactional(function () use ($author, $target, $input, $photo, $fingerprint): string {
            // Serialize submissions by the same account: retries and corrections cannot fork.
            if (!$this->repository->lockActiveAccount($author->id)) {
                throw new AccessDeniedException();
            }
            $existing = $this->repository->findRequest($author->id, $input->requestKey);
            if ($existing !== null) {
                if (!hash_equals($existing['payload_sha256'], $fingerprint)) {
                    throw new InvalidArgumentException('community.error.replay');
                }
                return $existing['id'];
            }

            if ($input->supersedesId !== null) {
                $previous = $this->repository->find($input->supersedesId, true);
                if ($previous === null || (int) $previous['author_id'] !== $author->id
                    || $previous['status'] !== 'approved'
                    || (int) $previous['snapshot_id'] !== $target->snapshotId
                    || $previous['feature_id'] !== $target->featureId
                    || $previous['attribute'] !== $input->attribute->value
                    || $input->observedAt < new DateTimeImmutable($previous['observed_at'])
                    || $this->repository->hasPendingOrApprovedCorrection($input->supersedesId)) {
                    throw new InvalidArgumentException('community.error.correction');
                }
            }

            $id = bin2hex(random_bytes(16));
            $this->repository->insert($id, $author->id, $target, $input, $fingerprint, $photo);
            return $id;
        });
    }

    public function review(CommunityUser $reviewer, string $id, ReviewInput $input): void
    {
        if (!$this->mode->isEnabled() || !$reviewer->isModerator()) {
            throw new AccessDeniedException();
        }

        $this->connection->transactional(function () use ($reviewer, $id, $input): void {
            if (!$this->repository->lockActiveAccount($reviewer->id, true)) {
                throw new AccessDeniedException();
            }
            // Lock in a separate statement, then read the latest review state. A
            // joined snapshot taken before waiting on a lock could be stale.
            if ($this->connection->fetchOne('SELECT id FROM community_observation WHERE id = :id FOR UPDATE', ['id' => $id]) === false) {
                throw new InvalidArgumentException('community.error.review');
            }
            $report = $this->repository->find($id);
            if ($report === null || $report['status'] !== 'pending') {
                throw new InvalidArgumentException('community.error.review');
            }
            if ((int) $report['author_id'] === $reviewer->id) {
                throw new AccessDeniedException();
            }

            $derivative = null;
            $masks = [];
            if ($input->publishPhoto) {
                $photo = $this->repository->privatePhoto($id);
                if ($photo === null) {
                    throw new InvalidArgumentException('community.error.photo');
                }
                $masks = $this->photos->parseMasks($input->masks, $photo);
                $derivative = $this->photos->redact($photo, $masks);
            }
            $this->repository->insertReview($id, $reviewer->id, $input->outcome, $input->reason, $derivative, $masks);
        });
    }
}
