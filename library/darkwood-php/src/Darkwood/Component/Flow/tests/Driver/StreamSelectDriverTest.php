<?php

declare(strict_types=1);

namespace Flow\Test\Driver;

use Flow\Driver\StreamSelectDriver;
use Flow\DriverInterface;
use Flow\FlowFactory;
use Flow\Ip;
use Flow\IpStrategy\MaxIpStrategy;
use Generator;


/**
 * @template T1
 * @template T2
 *
 * @extends DriverTestCase<T1,T2>
 */
class StreamSelectDriverTest extends DriverTestCase
{
    public function testConcurrentSocketPairOverlap()
    {
        $driver = new StreamSelectDriver();

        $sockets = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        self::assertNotFalse($sockets);
        [$left, $right] = $sockets;
        stream_set_blocking($left, false);
        stream_set_blocking($right, false);

        $order = [];

        $flow = (new FlowFactory($driver))->create(static function () use ($driver, &$order, $left, $right) {
            yield [static function (string $side) use ($driver, &$order, $left, $right): Generator {
                if ($side === 'writer') {
                    yield $driver->waitDelay(0.05);
                    fwrite($right, 'ping');
                    $order[] = 'written';

                    return 'written';
                }

                $order[] = 'wait-start';
                $ready = (yield $driver->waitReadable($left, 1.0));
                self::assertTrue($ready);
                $payload = fread($left, 16);
                $order[] = 'read:' . $payload;

                return (string) $payload;
            }, null, new MaxIpStrategy(2)];
        });

        $flow(new Ip('reader'));
        $flow(new Ip('writer'));
        $flow->await();

        fclose($left);
        fclose($right);

        self::assertSame(['wait-start', 'written', 'read:ping'], $order);
    }

    /**
     * @return DriverInterface<T1,T2>
     */
    protected function createDriver(): DriverInterface
    {
        return new StreamSelectDriver();
    }

    /**
     * Without a strategy limit, every waiting job starts at once: the driver used to admit one IP
     * per loop pass and sleep between passes, so 200 jobs of 0.2 s took about 2.5 s (EXP-027).
     */
    public function testWaitingJobsAreAllAdmittedInTheSamePass(): void
    {
        $driver = new StreamSelectDriver();
        $flow = (new FlowFactory($driver))->create(static function () use ($driver) {
            yield static function (int $n) use ($driver): Generator {
                yield $driver->waitDelay(0.2);

                return $n;
            };
        });

        for ($i = 0; $i < 200; $i++) {
            $flow(new Ip($i));
        }
        $start = hrtime(true);
        $flow->await();

        self::assertLessThan(1.0, (hrtime(true) - $start) / 1e9);
    }

    /**
     * Each admitted IP used to leave a reference cycle (the event's async closure held the event),
     * which only PHP's cycle collector reclaimed: 2,000 IPs through 2 stages left 24,000 values to collect and
     * the collector made per-IP cost grow with the queue (EXP-056). Counted, not timed.
     */
    public function testAdmittedIpsLeaveNoReferenceCycles(): void
    {
        $driver = new StreamSelectDriver();
        $flow = (new FlowFactory($driver))->create(static function () {
            yield static fn (int $n): int => $n + 1;
            yield static fn (int $n): int => $n + 1;
        });

        for ($i = 0; $i < 2000; $i++) {
            $flow(new Ip($i));
        }
        gc_collect_cycles();
        $enabled = gc_enabled();
        gc_disable();

        try {
            $flow->await();
            $collected = gc_collect_cycles();
        } finally {
            if ($enabled) {
                gc_enable();
            }
        }

        self::assertLessThan(100, $collected);
    }
}
