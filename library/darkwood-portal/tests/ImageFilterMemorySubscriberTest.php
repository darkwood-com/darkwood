<?php

declare(strict_types=1);

namespace App\Tests;

use App\EventSubscriber\ImageFilterMemorySubscriber;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

// The full suite can already exceed the 128M limit used by this fixture.
#[RunTestsInSeparateProcesses]
final class ImageFilterMemorySubscriberTest extends TestCase
{
    private string|false $memoryLimit;

    protected function setUp(): void
    {
        $this->memoryLimit = ini_get('memory_limit');
        ini_set('memory_limit', '128M');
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

        self::assertSame('128M', ini_get('memory_limit'));
    }

    private function dispatch(string $route): void
    {
        $request = new Request();
        $request->attributes->set('_route', $route);

        (new ImageFilterMemorySubscriber())(new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST));
    }
}
