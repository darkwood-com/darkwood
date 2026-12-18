<?php

declare(strict_types=1);

namespace App\Twig;

use App\Infrastructure\Mercure\MercureSubscribeUrlFactory;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Attribute\AsTwigFunction;

final readonly class MercureSubscribeExtension
{
    public function __construct(
        private MercureSubscribeUrlFactory $subscribeUrlFactory,
        private RequestStack $requestStack,
    ) {
    }

    /**
     * @param string|string[] $topics
     */
    #[AsTwigFunction(name: 'mercure_subscribe_url')]
    public function mercureSubscribeUrl(string|array $topics): string
    {
        $request = $this->requestStack->getCurrentRequest();
        if (!$request instanceof \Symfony\Component\HttpFoundation\Request) {
            throw new \RuntimeException('mercure_subscribe_url() requires an HTTP request.');
        }

        return $this->subscribeUrlFactory->create($request, (array) $topics);
    }
}
