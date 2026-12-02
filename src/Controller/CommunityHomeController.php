<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\Community\ObservationRepository;
use App\Security\CommunityUser;
use App\Service\Community\ObservationPresenter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class CommunityHomeController extends AbstractController
{
    #[Route(path: ['en' => '/community', 'bg' => '/bg/community'], name: 'app_community_home', methods: ['GET'])]
    public function index(ObservationRepository $repository, ObservationPresenter $presenter): Response
    {
        $user = $this->getUser();
        return $this->render('community/index.html.twig', [
            'current_page' => 'app_community_home',
            'own_reports' => $user instanceof CommunityUser ? $presenter->many($repository->own($user->id)) : [],
            'approved_reports' => $presenter->many($repository->approved()),
        ]);
    }

    #[Route(path: ['en' => '/community/moderation', 'bg' => '/bg/community/moderation'], name: 'app_community_moderation', methods: ['GET'])]
    #[IsGranted('ROLE_MODERATOR')]
    public function moderation(ObservationRepository $repository, ObservationPresenter $presenter): Response
    {
        return $this->render('community/moderation.html.twig', [
            'current_page' => 'app_community_moderation',
            'reports' => $presenter->many($repository->pending()),
        ]);
    }
}
