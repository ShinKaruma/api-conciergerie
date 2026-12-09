<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class PlatformHosts
{
    public function __construct(
        #[Autowire('%env(CONCIERWAY_PUBLIC_HOST)%')] private string $site,
        #[Autowire('%env(CONCIERWAY_ADMIN_HOST)%')] private string $admin,
        #[Autowire('%env(CONCIERWAY_API_HOST)%')] private string $api,
    ) {}

    #[AsEventListener(event: 'kernel.request', priority: 12)]
    public function restrictHost(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) return;
        $request = $event->getRequest();
        $path = $request->getPathInfo();
        $host = ($path === '/api' || str_starts_with($path, '/api/')) ? $this->api
            : (preg_match('~^/admin(?:/|$)~D', $path) ? $this->admin : $this->site);
        if ($host !== '' && $request->getHost() !== strtolower($host)) {
            throw new NotFoundHttpException();
        }
    }

    #[AsEventListener(event: 'kernel.response')]
    public function privateHeaders(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) return;
        $path = $event->getRequest()->getPathInfo();
        if (preg_match('~^/(?:admin|compte)(?:/|$)~D', $path)) {
            $event->getResponse()->headers->set('Cache-Control', 'private, no-store');
            $event->getResponse()->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $event->getResponse()->headers->set('Referrer-Policy', 'no-referrer');
        }
    }
}
