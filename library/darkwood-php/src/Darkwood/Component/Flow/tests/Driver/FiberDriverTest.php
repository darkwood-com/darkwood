<?php

declare(strict_types=1);

namespace Flow\Test\Driver;

use Fiber;
use Flow\Driver\FiberDriver;
use Flow\DriverInterface;
use Flow\Event;
use Flow\Event\PoolEvent;
use Flow\Event\PullEvent;
use Flow\Flow\Flow;
use Flow\Ip;
use Flow\IpStrategyInterface;

/**
 * @template T1
 * @template T2
 *
 * @extends DriverTestCase<T1,T2>
 */
class FiberDriverTest extends DriverTestCase
{
    use IdleCpuTrait;

    public function testDeferPreservesAnImmediateResolution(): void
    {
        $driver = new FiberDriver();

        self::assertSame('resolved', $driver->defer(static function ($complete): void {
            $complete('resolved');
        }));
    }

    public function testFractionalTimersKeepIndependentIdentifiersAndCanBeCancelledTwice(): void
    {
        $driver = new FiberDriver();
        $calls = [];

        $cancelDiscarded = $driver->tick(0.001, static function (): void {});
        $cancelDiscarded();
        $cancelDiscarded();

        $cancelB = null;
        $cancelB = $driver->tick(0.001, static function () use (&$calls, &$cancelB): void {
            $calls[] = 'b';
            $cancelB();
        });

        $cancelC = null;
        $cancelC = $driver->tick(0.001, static function () use (&$calls, &$cancelC): void {
            $calls[] = 'c';
            $cancelC();
        });

        $stream = ['fnFlows' => [], 'dispatchers' => []];
        $driver->await($stream);

        sort($calls);
        self::assertSame(['b', 'c'], $calls);
    }

    public function testFractionalDelayUsesSubSecondPrecision(): void
    {
        while (microtime(true) - floor(microtime(true)) > 0.05) {
            usleep(1_000);
        }

        $driver = new FiberDriver();
        $fiber = new Fiber(static function () use ($driver): void {
            $driver->delay(0.01);
        });
        $start = hrtime(true);

        $fiber->start();
        while ($fiber->isSuspended()) {
            $fiber->resume();
        }

        $elapsed = (hrtime(true) - $start) / 1_000_000_000;
        self::assertGreaterThanOrEqual(0.005, $elapsed);
        self::assertLessThan(0.2, $elapsed);
    }

    public function testWaitingDoesNotSpinTheProcessor(): void
    {
        self::assertWaitingDoesNotSpin(new FiberDriver());
    }

    public function testDelaysStayPreciseWhileTheLoopSleeps(): void
    {
        self::assertDelaysStayPrecise(new FiberDriver());
    }

    /**
     * A strategy may wait for its own clock in PULL (flowvox polls a receiver once a second), a deadline the
     * loop does not know. With a 200 ms idle sleep each such pull came up to 200 ms late, and the lateness
     * added up (EXP-115, A-056); the idle sleep is now capped at 20 ms (EXP-116).
     */
    public function testAStrategyWaitingForItsOwnClockIsServedOnTime(): void
    {
        $driver = new FiberDriver();
        $start = hrtime(true) / 1e9;
        // Due 300 ms after the first pull: between two wake-ups of a 200 ms sleep, so a long sleep shows.
        $strategy = new class implements IpStrategyInterface {
            public bool $emitted = false;

            private ?float $due = null;

            public static function getSubscribedEvents(): array
            {
                return [Event::PULL => 'pull', Event::POOL => 'pool'];
            }

            /** @param PullEvent<mixed> $event */
            public function pull(PullEvent $event): void
            {
                $this->due ??= hrtime(true) / 1e9 + 0.3;
                if (!$this->emitted && hrtime(true) / 1e9 >= $this->due) {
                    $this->emitted = true;
                    $event->addIp(new Ip($this->due));
                }
            }

            /** @param PoolEvent<mixed> $event */
            public function pool(PoolEvent $event): void
            {
                if (!$this->emitted) {
                    $event->addIps([new Ip()]);
                }
            }
        };
        $lateness = null;
        $flow = new Flow(static function (float $due) use (&$lateness): void {
            $lateness = hrtime(true) / 1e9 - $due;
        }, null, $strategy, null, null, $driver);
        // One timer, as in a worker: its 1 s deadline is the only one the loop knows.
        $cancel = null;
        $cancel = $driver->tick(1.0, static function () use (&$lateness, &$cancel, $start): void {
            if ($lateness !== null || hrtime(true) / 1e9 > $start + 5.0) {
                $cancel();
            }
        });
        $flow->await();

        self::assertNotNull($lateness);
        self::assertLessThan(0.06, $lateness);
    }

    /**
     * @return DriverInterface<T1,T2>
     */
    protected function createDriver(): DriverInterface
    {
        return new FiberDriver();
    }
}
