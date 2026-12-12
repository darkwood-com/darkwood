<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

use function in_array;
use function ini_get;

/**
 * GD decodes the whole source image before LiipImagine resizes it: a 24-megapixel upload needs about 100 MB
 * for the bitmap alone, and an outbound crop holds a second copy. Raise the limit only for those requests
 * (DARKWOOD-COM-NF) instead of raising it for every page.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 16)]
final readonly class ImageFilterMemorySubscriber
{
    public const string MEMORY_LIMIT = '512M';

    private const array FILTER_ROUTES = ['liip_imagine_filter', 'liip_imagine_filter_runtime'];

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !in_array($event->getRequest()->attributes->get('_route'), self::FILTER_ROUTES, true)) {
            return;
        }

        $current = ini_get('memory_limit');
        if ('-1' === $current || (false !== $current && ini_parse_quantity($current) >= ini_parse_quantity(self::MEMORY_LIMIT))) {
            return;
        }

        ini_set('memory_limit', self::MEMORY_LIMIT);
    }
}
