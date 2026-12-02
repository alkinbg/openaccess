<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class CommunityAccountController extends AbstractController
{
    #[Route(path: ['en' => '/community/login', 'bg' => '/bg/community/login'], name: 'app_community_login', methods: ['GET', 'POST'])]
    public function login(Request $request, AuthenticationUtils $authentication): Response
    {
        if ($request->isMethod('POST')) {
            throw $this->createAccessDeniedException('Login must be processed by the security firewall.');
        }
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('app_community_home');
        }

        return $this->render('community/login.html.twig', [
            'current_page' => 'app_community_login',
            'login_failed' => $authentication->getLastAuthenticationError() !== null,
        ]);
    }

    #[Route(path: ['en' => '/community/logout', 'bg' => '/bg/community/logout'], name: 'app_community_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('Logout must be intercepted by the security firewall.');
    }
}
