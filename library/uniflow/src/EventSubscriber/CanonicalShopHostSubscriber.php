<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class CanonicalShopHostSubscriber
{
    #[AsEventListener(event: KernelEvents::REQUEST, priority: 512)]
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || 'www.uniflow.io' !== $request->getHost()) {
            return;
        }

        $event->setResponse(new RedirectResponse(
            'https://uniflow.io/' . ltrim($request->getRequestUri(), '/'),
            Response::HTTP_PERMANENTLY_REDIRECT,
        ));
    }
}
