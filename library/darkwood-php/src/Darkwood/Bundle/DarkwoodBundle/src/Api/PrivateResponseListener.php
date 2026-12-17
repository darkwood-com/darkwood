<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Api;

use Symfony\Component\HttpKernel\Event\ResponseEvent;

/** Explicit route names only. Never change authentication, cookies or Vary. */
final readonly class PrivateResponseListener
{
    /** @param list<string> $routes */
    public function __construct(private array $routes) {}

    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || !in_array($event->getRequest()->attributes->get('_route'), $this->routes, true)) {
            return;
        }

        $headers = $event->getResponse()->headers;
        $headers->set('Cache-Control', 'private, no-store');
        $id = $event->getRequest()->headers->get('X-Request-ID') ?? '';
        $headers->set('X-Request-ID', preg_match('/^[a-f0-9]{32}$/D', $id) ? $id : bin2hex(random_bytes(16)));
    }
}
