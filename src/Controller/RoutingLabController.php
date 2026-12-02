<?php

declare(strict_types=1);

namespace App\Controller;

use App\DTO\Routing\MobilityProfile;
use App\Enum\Routing\UnknownPolicy;
use App\Service\Routing\DijkstraRouter;
use App\Service\Routing\SyntheticRoutingLab;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

final class RoutingLabController extends AbstractController
{
    #[Route(path: ['en' => '/lab/routing', 'bg' => '/bg/lab/routing'], name: 'app_routing_lab', methods: ['GET'])]
    public function experiment(
        Request $request,
        SyntheticRoutingLab $lab,
        DijkstraRouter $router,
        #[Autowire('%kernel.environment%')] string $environment,
    ): Response {
        if (!in_array($environment, ['dev', 'test'], true)) {
            throw $this->createNotFoundException();
        }
        $query = $request->query->all();
        $scenario = $query['scenario'] ?? 'detour';
        $profileName = $query['profile'] ?? 'wheelchair';
        $mode = $query['mode'] ?? 'strict';
        if (!is_string($scenario) || !isset(SyntheticRoutingLab::SCENARIOS[$scenario])
            || !is_string($profileName) || !in_array($profileName, ['wheelchair', 'stroller'], true)
            || !is_string($mode) || UnknownPolicy::tryFrom($mode) === null) {
            throw new BadRequestHttpException('Invalid synthetic experiment selection.');
        }

        $profile = MobilityProfile::named($profileName);
        [$from, $to] = $lab->endpoints($scenario);
        // Only the fixed synthetic graph can reach the browser. The real
        // geographic graph has no route controller, coordinate input or API.
        $graph = $lab->graph();
        $result = $router->find($graph, $from, $to, $profile, UnknownPolicy::from($mode));
        $response = $this->render('routing/lab.html.twig', [
            'current_page' => 'app_routing_lab',
            'current_page_parameters' => ['scenario' => $scenario, 'profile' => $profileName, 'mode' => $mode],
            'scenarios' => array_keys(SyntheticRoutingLab::SCENARIOS),
            'scenario' => $scenario,
            'profile_name' => $profileName,
            'profile' => $profile,
            'mode' => $mode,
            'from' => $from,
            'to' => $to,
            'result' => $result,
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
