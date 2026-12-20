<?php

declare(strict_types=1);

namespace Flow\Test\IpStrategy;

use Flow\Driver\FiberDriver;
use Flow\FlowFactory;
use Flow\Ip;
use Flow\IpStrategy\BurstIpStrategy;
use PHPUnit\Framework\TestCase;

final class BurstTest extends TestCase
{
    public function testAdmissionAndCapacity(): void
    {
        $driver = new FiberDriver();
        $entered = $done = [];
        $active = $peak = 0;
        $flow = (new FlowFactory($driver))->create(static function () use ($driver, &$entered, &$active, &$peak, &$done) {
            yield [static function (int $i) use ($driver, &$entered, &$active, &$peak) {
                $entered[] = $i;
                $peak = max($peak, ++$active);
                $driver->delay($i % 2 ? 0.0003 : 0.00005);
                $active--;

                return $i;
            }, null, new BurstIpStrategy(4)];
            yield [static function (int $i) use (&$done) {
                $done[] = $i;
            }, null, new BurstIpStrategy(2)];
        });
        foreach (range(1, 200) as $i) {
            $flow(new Ip($i));
        }
        $flow->await();
        sort($done);
        self::assertSame(range(1, 200), $entered);
        self::assertSame($entered, $done);
        self::assertSame(4, $peak);
        self::assertSame(0, $active);
    }
}
