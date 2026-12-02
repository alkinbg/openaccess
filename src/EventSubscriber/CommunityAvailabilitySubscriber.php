<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Service\Community\CommunityMode;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

final readonly class CommunityAvailabilitySubscriber implements EventSubscriberInterface
{
    public function __construct(private CommunityMode $mode)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['guard', 16],
            KernelEvents::RESPONSE => ['protectResponse', 0],
        ];
    }

    public function guard(RequestEvent $event): void
    {
        if ($this->isCommunityRequest($event->getRequest()) && !$this->mode->isEnabled()) {
            throw new NotFoundHttpException();
        }
    }

    public function protectResponse(ResponseEvent $event): void
    {
        if ($this->isCommunityRequest($event->getRequest())) {
            $event->getResponse()->headers->set('Cache-Control', 'private, no-store');
            $event->getResponse()->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }
    }

    private function isCommunityRequest(Request $request): bool
    {
        $route = (string) $request->attributes->get('_route', '');

        return str_starts_with($route, 'app_community_') || str_starts_with($route, 'api_community_');
    }
}
