<?php

declare(strict_types=1);

namespace App\Controller;

use App\DTO\Community\ObservationInput;
use App\DTO\Community\ReportTarget;
use App\DTO\Community\ReviewInput;
use App\Enum\Community\ObservationAttribute;
use App\Repository\Community\ObservationRepository;
use App\Repository\Community\ReportTargetRepository;
use App\Security\CommunityUser;
use App\Security\ObservationVoter;
use App\Service\Community\ObservationPresenter;
use App\Service\Community\ObservationService;
use App\Service\Community\PhotoSanitizer;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class CommunityReportController extends AbstractController
{
    private const string REPORT_ID = '[a-f0-9]{32}';

    #[Route(path: ['en' => '/community/report/{feature}', 'bg' => '/bg/community/report/{feature}'], name: 'app_community_submit', requirements: ['feature' => ReportTarget::PATTERN], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function submit(
        string $feature,
        Request $request,
        ReportTargetRepository $targets,
        ObservationRepository $repository,
        ObservationService $service,
        PhotoSanitizer $photos,
        #[Target('community_reports')] RateLimiterFactoryInterface $limiter,
    ): Response {
        $target = $targets->find($feature) ?? throw $this->createNotFoundException();
        $actor = $this->actor();
        $attributes = array_values(array_filter(ObservationAttribute::cases(), static fn (ObservationAttribute $attribute): bool => $attribute->appliesTo($target->category)));
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $form = [
            'attribute' => $attributes[0]->value,
            'value' => '',
            'observed_at' => $now->format('Y-m-d\TH:i'),
            'request_key' => bin2hex(random_bytes(16)),
            'supersedes' => '',
        ];
        $error = null;
        if ($request->isMethod('POST')) {
            $params = $request->request->all();
            $this->requireCsrf('community-report:'.$feature, $params['_token'] ?? null);
            $this->consume($limiter, $actor->id);
            foreach (array_keys($form) as $key) {
                if (isset($params[$key]) && is_string($params[$key]) && strlen($params[$key]) <= 64) {
                    $form[$key] = $params[$key];
                }
            }
            try {
                $input = ObservationInput::fromParameters($params, $target->category, $now);
                $upload = $request->files->get('photo');
                if ($upload !== null && (!$upload instanceof UploadedFile || ($params['photo_permission'] ?? null) !== 'yes')) {
                    throw new InvalidArgumentException('community.error.privacy');
                }
                $photo = $upload instanceof UploadedFile ? $photos->sanitize($upload) : null;
                $id = $service->submit($actor, $target, $input, $photo);

                return $this->redirectToRoute('app_community_detail', ['id' => $id], Response::HTTP_SEE_OTHER);
            } catch (InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        } elseif ($request->query->has('supersedes')) {
            $id = $request->query->all()['supersedes'];
            if (!is_string($id) || !preg_match('/\A'.self::REPORT_ID.'\z/D', $id)) {
                throw $this->createNotFoundException();
            }
            $previous = $repository->find($id);
            if ($previous === null || !$this->isGranted(ObservationVoter::CORRECT, $previous)
                || (int) $previous['snapshot_id'] !== $target->snapshotId || $previous['feature_id'] !== $feature) {
                throw $this->createNotFoundException();
            }
            $form['attribute'] = $previous['attribute'];
            $form['supersedes'] = $id;
        }

        // Never forward arbitrary invalid request data into locale URLs.
        if (!preg_match('/\A'.self::REPORT_ID.'\z/D', $form['request_key'])) {
            $form['request_key'] = bin2hex(random_bytes(16));
        }
        if ($form['supersedes'] !== '' && !preg_match('/\A'.self::REPORT_ID.'\z/D', $form['supersedes'])) {
            $form['supersedes'] = '';
        }

        return $this->render('community/report.html.twig', [
            'current_page' => 'app_community_submit',
            'current_page_parameters' => ['feature' => $feature] + ($form['supersedes'] !== '' ? ['supersedes' => $form['supersedes']] : []),
            'target' => $target,
            'attributes' => $attributes,
            'form' => $form,
            'error' => $error,
        ], new Response(status: $error === null ? 200 : 422));
    }

    #[Route(path: ['en' => '/community/reports/{id}', 'bg' => '/bg/community/reports/{id}'], name: 'app_community_detail', requirements: ['id' => self::REPORT_ID], methods: ['GET'])]
    public function detail(string $id, ObservationRepository $repository, ObservationPresenter $presenter): Response
    {
        $row = $repository->find($id) ?? throw $this->createNotFoundException();
        return $this->renderDetail($row, $presenter);
    }

    #[Route(path: ['en' => '/community/moderation/{id}', 'bg' => '/bg/community/moderation/{id}'], name: 'app_community_review', requirements: ['id' => self::REPORT_ID], methods: ['POST'])]
    #[IsGranted('ROLE_MODERATOR')]
    public function review(
        string $id,
        Request $request,
        ObservationRepository $repository,
        ObservationPresenter $presenter,
        ObservationService $service,
        #[Target('community_reviews')] RateLimiterFactoryInterface $limiter,
    ): Response {
        $row = $repository->find($id) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(ObservationVoter::REVIEW, $row);
        $params = $request->request->all();
        $this->requireCsrf('community-review:'.$id, $params['_token'] ?? null);
        $actor = $this->actor();
        $this->consume($limiter, $actor->id);
        try {
            $service->review($actor, $id, ReviewInput::fromParameters($params));
        } catch (InvalidArgumentException $exception) {
            return $this->renderDetail($repository->find($id) ?? throw $this->createNotFoundException(), $presenter, $exception->getMessage());
        }

        return $this->redirectToRoute('app_community_detail', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    #[Route('/api/v1/reports/{id}', name: 'api_community_report', requirements: ['id' => self::REPORT_ID], methods: ['GET'])]
    public function api(string $id, ObservationRepository $repository, ObservationPresenter $presenter): JsonResponse
    {
        $row = $repository->find($id);
        if ($row === null || $row['status'] !== 'approved') {
            return new JsonResponse(['error' => 'report_not_found'], 404);
        }

        return new JsonResponse($presenter->present($row));
    }

    #[Route('/community/reports/{id}/photo/private', name: 'app_community_private_photo', requirements: ['id' => self::REPORT_ID], methods: ['GET'])]
    public function privatePhoto(string $id, ObservationRepository $repository): Response
    {
        $row = $repository->find($id);
        if ($row === null || !$this->isGranted(ObservationVoter::VIEW_PRIVATE, $row)) {
            throw $this->createNotFoundException();
        }
        $photo = $repository->privatePhoto($id) ?? throw $this->createNotFoundException();

        return $this->imageResponse($photo->content);
    }

    #[Route('/community/reports/{id}/photo', name: 'app_community_public_photo', requirements: ['id' => self::REPORT_ID], methods: ['GET'])]
    public function publicPhoto(string $id, ObservationRepository $repository): Response
    {
        return $this->imageResponse($repository->publicPhoto($id) ?? throw $this->createNotFoundException());
    }

    private function renderDetail(array $row, ObservationPresenter $presenter, ?string $error = null): Response
    {
        $private = $this->isGranted(ObservationVoter::VIEW_PRIVATE, $row);
        if ($row['status'] !== 'approved' && !$private) {
            throw $this->createNotFoundException();
        }

        return $this->render('community/detail.html.twig', [
            'current_page' => 'app_community_detail',
            'current_page_parameters' => ['id' => $row['id']],
            'report' => $presenter->present($row),
            'private_photo' => $private && (int) $row['has_private_photo'] === 1,
            'photo_width' => $private ? $row['photo_width'] : null,
            'photo_height' => $private ? $row['photo_height'] : null,
            'can_review' => $this->isGranted(ObservationVoter::REVIEW, $row),
            'can_correct' => $this->isGranted(ObservationVoter::CORRECT, $row),
            'error' => $error,
        ], new Response(status: $error === null ? 200 : 422));
    }

    private function actor(): CommunityUser
    {
        $actor = $this->getUser();
        if (!$actor instanceof CommunityUser) {
            throw $this->createAccessDeniedException();
        }
        return $actor;
    }

    private function requireCsrf(string $id, mixed $token): void
    {
        if (!is_string($token) || !$this->isCsrfTokenValid($id, $token)) {
            throw $this->createAccessDeniedException();
        }
    }

    private function consume(RateLimiterFactoryInterface $limiter, int $actor): void
    {
        $limit = $limiter->create((string) $actor)->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(max(1, $limit->getRetryAfter()->getTimestamp() - time()));
        }
    }

    private function imageResponse(string $bytes): Response
    {
        return new Response($bytes, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline; filename="observation.jpg"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
