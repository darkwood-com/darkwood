<?php

declare(strict_types=1);

namespace Flow\Test\Driver;

use Flow\DriverInterface;
use Flow\FlowFactory;
use Flow\Ip;

/**
 * Waiting must be cheap and precise. A job waiting in delay() and an idle timer must not keep a CPU core busy. Fiber, Amp and React
 * used to re-run their loop on every pass without waiting, burning about 1 s of CPU per second of
 * wait (EXP-027, EXP-028, EXP-030).
 */
trait IdleCpuTrait
{
    /**
     * @param DriverInterface<mixed, mixed> $driver
     */
    private static function assertWaitingDoesNotSpin(DriverInterface $driver): void
    {
        $flow = (new FlowFactory($driver))->create(static function () use ($driver) {
            yield static function (int $n) use ($driver): int {
                $driver->delay(0.3);

                return $n;
            };
        });
        $flow(new Ip(1));
        $cancel = $driver->tick(0.1, static function (): void {});
        $stop = null;
        $stop = $driver->tick(0.6, static function () use (&$stop, $cancel): void {
            $cancel();
            $stop();
        });

        $before = getrusage();
        $flow->await();
        $after = getrusage();

        $cpu = ($after['ru_utime.tv_sec'] - $before['ru_utime.tv_sec']) + ($after['ru_utime.tv_usec'] - $before['ru_utime.tv_usec']) / 1e6
            + ($after['ru_stime.tv_sec'] - $before['ru_stime.tv_sec']) + ($after['ru_stime.tv_usec'] - $before['ru_stime.tv_usec']) / 1e6;
        self::assertLessThan(0.15, $cpu);
    }

    /**
     * Sleeping instead of spinning must not make timers late: the OS may end a sleep up to half
     * its length late (macOS), which made delay(0.01) 5 ms late (EXP-031).
     *
     * @param DriverInterface<mixed, mixed> $driver
     * @param float                         $maxMedianLateness seconds
     */
    private static function assertDelaysStayPrecise(DriverInterface $driver, float $maxMedianLateness = 0.0025): void
    {
        $lateness = [];
        for ($run = 0; $run < 5; $run++) {
            $flow = (new FlowFactory($driver))->create(static function () use ($driver, &$lateness) {
                yield static function (int $n) use ($driver, &$lateness): int {
                    $start = hrtime(true);
                    $driver->delay(0.01);
                    $lateness[] = (hrtime(true) - $start) / 1e9 - 0.01;

                    return $n;
                };
            });
            $flow(new Ip(1));
            $flow->await();
        }
        sort($lateness);

        self::assertLessThan($maxMedianLateness, $lateness[2]);
    }
}
