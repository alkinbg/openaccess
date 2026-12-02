<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\Attribute\Route;

final class DesignPreviewController extends AbstractController
{
    #[Route(path: ['en' => '/preview/map', 'bg' => '/bg/preview/map'], name: 'app_preview_map', methods: ['GET'])]
    public function map(): Response
    {
        return $this->render('preview/map.html.twig', ['current_page' => 'app_preview_map']);
    }

    #[Route(path: ['en' => '/preview/route', 'bg' => '/bg/preview/route'], name: 'app_preview_route', methods: ['GET'])]
    public function route(KernelInterface $kernel): Response
    {
        return $this->render('preview/route.html.twig', [
            'current_page' => 'app_preview_route',
            'routing_lab_enabled' => in_array($kernel->getEnvironment(), ['dev', 'test'], true),
        ]);
    }

    #[Route(path: ['en' => '/preview/report', 'bg' => '/bg/preview/report'], name: 'app_preview_report', methods: ['GET'])]
    public function report(): Response
    {
        return $this->render('preview/report.html.twig', ['current_page' => 'app_preview_report']);
    }
}
