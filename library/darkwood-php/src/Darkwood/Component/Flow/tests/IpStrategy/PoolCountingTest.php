<?php

declare(strict_types=1);

namespace Flow\Test\IpStrategy;

use Flow\Event\PoolEvent;
use Flow\Event\PushEvent;
use Flow\Ip;
use Flow\IpStrategy\MaxIpStrategy;
use PHPUnit\Framework\TestCase;

final class PoolCountingTest extends TestCase
{
    public function testSnapshotsAndNestedCounts(): void
    {
        $pool = new PoolEvent();
        self::assertSame(0, $pool->size());
        $a = new Ip(1);
        $b = new Ip(2);
        $chunk = ['first' => $a];
        $pool->addIps($chunk);
        $chunk['first'] = $b;
        $strategy = new MaxIpStrategy(1, new MaxIpStrategy());
        $strategy->push(new PushEvent($b));
        $strategy->pool($pool);
        self::assertSame(2, $pool->size());
        self::assertSame([$a, $b], $pool->getIps());
        $pool->addIps([$a]);
        self::assertSame(3, $pool->size());
    }
}
