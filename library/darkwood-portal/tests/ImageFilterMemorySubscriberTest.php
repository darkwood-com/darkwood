<?php

declare(strict_types=1);

namespace App\Tests;

use App\EventSubscriber\ImageFilterMemorySubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

use function ini_get;

final class ImageFilterMemorySubscriberTest extends TestCase
{
    // Leave room for the booted Symfony kernel while staying below the image limit.
    private const string INITIAL_LIMIT = '256M';

    private false|string $memoryLimit;

    protected function setUp(): void
    {
        $this->memoryLimit = ini_get('memory_limit');
        ini_set('memory_limit', self::INITIAL_LIMIT);
    }

    protected function tearDown(): void
    {
        ini_set('memory_limit', false === $this->memoryLimit ? '-1' : $this->memoryLimit);
    }

    public function testImageFilterRequestsGetTheLargerLimit(): void
    {
        $this->dispatch('liip_imagine_filter');

        self::assertSame(ImageFilterMemorySubscriber::MEMORY_LIMIT, ini_get('memory_limit'));
    }

    public function testOtherRequestsKeepTheConfiguredLimit(): void
    {
        $this->dispatch('blog_article');

        self::assertSame(self::INITIAL_LIMIT, ini_get('memory_limit'));
    }

    private function dispatch(string $route): void
    {
        $request = new Request();
        $request->attributes->set('_route', $route);

        (new ImageFilterMemorySubscriber())(new RequestEvent(self::createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST));
    }
}
