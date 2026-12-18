<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class FlowEmbedHeadersSubscriber
{
    #[AsEventListener(event: KernelEvents::RESPONSE, priority: -100)]
    public function allowDarkwoodEmbed(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || 'app_shop_flow_embed' !== $event->getRequest()->attributes->get('_route')) {
            return;
        }

        $event->getResponse()->headers->remove('X-Frame-Options');
    }
}
