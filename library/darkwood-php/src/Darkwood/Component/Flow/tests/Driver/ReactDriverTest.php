<?php

declare(strict_types=1);

namespace Flow\Test\Driver;

use Flow\Driver\ReactDriver;
use Flow\DriverInterface;

/**
 * @template T1
 * @template T2
 *
 * @extends DriverTestCase<T1,T2>
 */
class ReactDriverTest extends DriverTestCase
{
    use IdleCpuTrait;

    public function testWaitingDoesNotSpinTheProcessor(): void
    {
        self::assertWaitingDoesNotSpin(new ReactDriver());
    }

    public function testDelaysStayPreciseWhileTheLoopSleeps(): void
    {
        self::assertDelaysStayPrecise(new ReactDriver());
    }

    /**
     * The loop itself wakes about 0.5 ms late; delay() now yields to the loop in its last millisecond
     * instead of sleeping, so a 10 ms delay ends within a few microseconds (EXP-062).
     */
    public function testDelaysEndWithinAFifthOfAMillisecond(): void
    {
        self::assertDelaysStayPrecise(new ReactDriver(), 0.0002);
    }

    /**
     * @return DriverInterface<T1,T2>
     */
    protected function createDriver(): DriverInterface
    {
        return new ReactDriver();
    }
}
