<?php

declare(strict_types=1);

namespace App\Tests;

use App\Kernel;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;

final class KernelTest extends TestCase
{
    public function testProductionBundleRegistration(): void
    {
        $kernel = new Kernel('prod', false);
        $bundles = [];
        foreach ($kernel->registerBundles() as $bundle) {
            self::assertArrayNotHasKey($bundle->getName(), $bundles);
            $bundles[$bundle->getName()] = $bundle::class;
        }
        self::assertContains(FrameworkBundle::class, $bundles);
        self::assertArrayNotHasKey('WebProfilerBundle', $bundles);
    }
}
