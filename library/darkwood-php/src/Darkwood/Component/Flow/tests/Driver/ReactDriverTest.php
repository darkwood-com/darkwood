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

    /**
     * @return DriverInterface<T1,T2>
     */
    protected function createDriver(): DriverInterface
    {
        return new ReactDriver();
    }

    public function testWaitingDoesNotSpinTheProcessor(): void
    {
        self::assertWaitingDoesNotSpin(new ReactDriver());
    }

    public function testDelaysStayPreciseWhileTheLoopSleeps(): void
    {
        self::assertDelaysStayPrecise(new ReactDriver());
    }
}
