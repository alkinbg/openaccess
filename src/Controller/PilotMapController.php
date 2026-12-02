<?php

declare(strict_types=1);

namespace App\Controller;

use App\DTO\Mapping\PilotMapQuery;
use App\Repository\Community\ObservationRepository;
use App\Repository\Community\ReportTargetRepository;
use App\Service\Community\CommunityMode;
use App\Service\Community\ObservationPresenter;
use App\Service\Mapping\PilotMapService;
use InvalidArgumentException;
use OverflowException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

final class PilotMapController extends AbstractController
{
    private const int PAGE_SIZE = 8;
    private const array FILTERS = ['all', 'pedestrian', 'road_context', 'point'];

    #[Route(path: ['en' => '/map', 'bg' => '/bg/map'], name: 'app_pilot_map', methods: ['GET'])]
    public function map(Request $request, PilotMapService $service, CommunityMode $communityMode, ReportTargetRepository $targets, ObservationRepository $observations, ObservationPresenter $presenter): Response
    {
        $parameters = $request->query->all();
        try {
            // The page always exposes the complete bounded pilot, not an arbitrary viewport.
            $query = PilotMapQuery::fromParameters(['profile' => $parameters['profile'] ?? 'wheelchair']);
            $filter = $parameters['filter'] ?? 'pedestrian';
            $page = filter_var($parameters['page'] ?? '1', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
            $selectedId = $parameters['feature'] ?? null;
            if (!is_string($filter) || !in_array($filter, self::FILTERS, true) || $page === false
                || ($selectedId !== null && (!is_string($selectedId) || !preg_match('/\A(?:w[1-9][0-9]{0,18}-[0-9]{1,6}|n[1-9][0-9]{0,18})\z/', $selectedId)))) {
                throw new InvalidArgumentException('Invalid map list selection.');
            }
        } catch (InvalidArgumentException $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        }

        try {
            $data = $service->read($query);
        } catch (OverflowException) {
            $data = null;
        }
        $features = $data['features'] ?? [];
        $filtered = [];
        $selected = null;
        foreach ($features as $feature) {
            if ($filter === 'all' || $feature['properties']['category'] === $filter) {
                $filtered[] = $feature;
            }
            if ($feature['id'] === $selectedId) {
                $selected = $feature;
            }
        }
        $pages = max(1, (int) ceil(count($filtered) / self::PAGE_SIZE));
        $page = min($page, $pages);
        $localeParameters = ['profile' => $query->profile, 'filter' => $filter, 'page' => $page];
        if ($selectedId !== null) {
            $localeParameters['feature'] = $selectedId;
        }

        $communityTarget = $selected !== null && $communityMode->isEnabled() ? $targets->find($selected['id']) : null;

        return $this->render('map/index.html.twig', [
            'current_page' => 'app_pilot_map',
            'current_page_parameters' => $localeParameters,
            'profiles' => PilotMapQuery::PROFILES,
            'profile' => $query->profile,
            'filters' => self::FILTERS,
            'filter' => $filter,
            'metadata' => $data['metadata'] ?? null,
            'items' => array_slice($filtered, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE),
            'total' => count($filtered),
            'page' => $page,
            'pages' => $pages,
            'selected' => $selected,
            'community_target' => $communityTarget,
            'community_reports' => $communityTarget !== null ? $presenter->many($observations->approved($communityTarget)) : [],
            'selection_missing' => $selectedId !== null && $selected === null,
        ]);
    }

    #[Route('/api/v1/map/features', name: 'api_pilot_map_features', methods: ['GET'])]
    public function features(Request $request, PilotMapService $service): JsonResponse
    {
        try {
            $query = PilotMapQuery::fromParameters($request->query->all());
            $data = $service->read($query);
        } catch (InvalidArgumentException) {
            return new JsonResponse(['error' => 'invalid_map_query'], Response::HTTP_BAD_REQUEST);
        } catch (OverflowException) {
            return new JsonResponse(['error' => 'feature_limit_exceeded'], Response::HTTP_SERVICE_UNAVAILABLE);
        }
        if ($data === null) {
            return new JsonResponse(['error' => 'pilot_snapshot_unavailable'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        // Keep tags a JSON object even when empty, while Twig receives iterable arrays.
        foreach ($data['features'] as &$feature) {
            $feature['properties']['tags'] = (object) $feature['properties']['tags'];
        }
        unset($feature);

        return new JsonResponse($data, Response::HTTP_OK, [
            'Content-Type' => 'application/geo+json',
            'Cache-Control' => 'no-store',
        ]);
    }
}
