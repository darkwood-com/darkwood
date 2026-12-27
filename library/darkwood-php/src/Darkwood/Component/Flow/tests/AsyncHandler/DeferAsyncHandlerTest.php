<?php

declare(strict_types=1);

namespace Flow\Test\AsyncHandler;

use Flow\AsyncHandler\DeferAsyncHandler;
use Flow\Driver\AmpDriver;
use Flow\Driver\FiberDriver;
use Flow\Driver\PollDriver;
use Flow\Driver\ReactDriver;
use Flow\Driver\StreamSelectDriver;
use Flow\DriverInterface;
use Flow\Event\AsyncEvent;
use Flow\Event\PoolEvent;
use Flow\Exception\UnhandledErrorsException;
use Flow\Flow\Flow;
use Flow\Ip;
use Flow\IpStrategy\MaxIpStrategy;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

use function PHPUnit\Framework\assertSame;

class DeferAsyncHandlerTest extends TestCase
{
    /**
     * EXP-076, EXP-077: an exception thrown by a deferred callback must become that IP's error value
     * and leave the other IPs alone. It crashed the run with "Cannot use object as array" (stream
     * drivers, Amp), hung FiberDriver (the IP never completed) and was only logged as an unhandled
     * promise rejection by ReactDriver.
     *
     * @param DriverInterface<mixed, mixed> $driver
     */
    #[DataProvider('provideThrowingDeferredCallbackBecomesAnErrorValueCases')]
    public function testThrowingDeferredCallbackBecomesAnErrorValue(DriverInterface $driver): void
    {
        $delivered = [];
        $flow = (new Flow(static function (array $args) {
            [$n, $defer] = $args;

            return $defer(static function ($complete) use ($n): void {
                if ($n === 3) {
                    throw new RuntimeException('defer callback failed');
                }
                $complete([$n * 10]);
            });
        }, null, new MaxIpStrategy(8), null, new DeferAsyncHandler(), $driver, true))
            ->fn(new Flow(static function (int $value) use (&$delivered): void {
                $delivered[] = $value;
            }, null, null, null, null, $driver, true))
        ;
        for ($i = 0; $i < 8; $i++) {
            $flow(new Ip($i));
        }

        try {
            $flow->await();
            self::fail('The deferred callback error was not reported.');
        } catch (UnhandledErrorsException $exception) {
            self::assertSame(1, $exception->getTotal());
            self::assertSame('defer callback failed', $exception->getPrevious()?->getMessage());
        }
        sort($delivered);
        self::assertSame([0, 10, 20, 40, 50, 60, 70], $delivered);
    }

    /**
     * EXP-083: no test ran a deferred job on StreamSelectDriver or PollDriver, whose defer() completes
     * synchronously (EXP-076); a deferred callback that completes before returning delivers on every driver.
     *
     * @param DriverInterface<mixed, mixed> $driver
     */
    #[DataProvider('provideThrowingDeferredCallbackBecomesAnErrorValueCases')]
    public function testSynchronousDeferredCallbackDeliversOnEveryDriver(DriverInterface $driver): void
    {
        $delivered = [];
        $flow = (new Flow(static function (array $args) {
            [$n, $defer] = $args;

            return $defer(static function ($complete) use ($n): void {
                $complete([$n * 10]);
            });
        }, null, new MaxIpStrategy(8), null, new DeferAsyncHandler(), $driver, true))
            ->fn(new Flow(static function (int $value) use (&$delivered): void {
                $delivered[] = $value;
            }, null, null, null, null, $driver, true))
        ;
        for ($i = 0; $i < 8; $i++) {
            $flow(new Ip($i));
        }
        $flow->await();
        sort($delivered);
        self::assertSame([0, 10, 20, 30, 40, 50, 60, 70], $delivered);
    }

    /**
     * EXP-083: outside strict mode, the error of a throwing deferred callback reaches the error job and
     * the other IPs are delivered (EXP-077 only covered strict mode).
     *
     * @param DriverInterface<mixed, mixed> $driver
     */
    #[DataProvider('provideThrowingDeferredCallbackBecomesAnErrorValueCases')]
    public function testThrowingDeferredCallbackReachesTheErrorJob(DriverInterface $driver): void
    {
        $delivered = [];
        $errors = [];
        $flow = (new Flow(static function (array $args) {
            [$n, $defer] = $args;

            return $defer(static function ($complete) use ($n): void {
                if ($n === 3) {
                    throw new RuntimeException('defer callback failed');
                }
                $complete([$n * 10]);
            });
        }, static function (Throwable $error) use (&$errors): void {
            $errors[] = ($error->getPrevious() ?? $error)->getMessage();
        }, new MaxIpStrategy(8), null, new DeferAsyncHandler(), $driver))
            ->fn(new Flow(static function (int $value) use (&$delivered): void {
                $delivered[] = $value;
            }, null, null, null, null, $driver))
        ;
        for ($i = 0; $i < 8; $i++) {
            $flow(new Ip($i));
        }
        $flow->await();
        sort($delivered);
        self::assertSame(['defer callback failed'], $errors);
        self::assertSame([0, 10, 20, 40, 50, 60, 70], $delivered);
    }

    /**
     * @return iterable<string, array{DriverInterface<mixed, mixed>}>
     */
    public static function provideThrowingDeferredCallbackBecomesAnErrorValueCases(): iterable
    {
        yield 'fiber' => [new FiberDriver()];
        yield 'select' => [new StreamSelectDriver()];
        yield 'poll' => [new PollDriver()];
        yield 'amp' => [new AmpDriver()];
        yield 'react' => [new ReactDriver()];
    }

    public function testAsyncEvent(): void
    {
        $result = null;

        $event = new AsyncEvent(
            static fn ($x) => $x,
            static fn ($x) => $x,
            static function (array $args) use (&$result) {
                [[$n1, $n2], $defer] = $args;
                $result = $n1 + $n2;

                return static function ($callback) use ($result): void {
                    $callback([$result]);
                };
            },
            new Ip([1, 7]),
            static function (): void {}
        );

        $asyncHandler = new DeferAsyncHandler();
        $asyncHandler->async($event);
        assertSame(8, $result);
    }

    public function testCallbackFailureReleasesTheActiveIp(): void
    {
        $handler = new DeferAsyncHandler();
        $event = new AsyncEvent(
            static fn ($job) => $job,
            static fn ($job) => $job,
            static fn (array $args) => static function ($next) use ($args): void {
                $next([$args[0]]);
            },
            new Ip('value'),
            static function (): never {
                throw new LogicException('callback failed');
            },
        );

        try {
            $handler->async($event);
            self::fail('The callback exception was not propagated.');
        } catch (LogicException $exception) {
            self::assertSame('callback failed', $exception->getMessage());
        }

        $pool = new PoolEvent();
        $handler->pool($pool);
        self::assertSame([], $pool->getIps());
    }

    public function testContinuationCanOnlyCompleteOnce(): void
    {
        $calls = 0;
        $handler = new DeferAsyncHandler();
        $event = new AsyncEvent(
            static fn ($job) => $job,
            static fn ($job) => $job,
            static fn (array $args) => static function ($next) use ($args): void {
                $next([$args[0]]);
                $next([$args[0]]);
            },
            new Ip('value'),
            static function () use (&$calls): void {
                $calls++;
            },
        );

        $this->expectException(LogicException::class);

        try {
            $handler->async($event);
        } finally {
            $pool = new PoolEvent();
            $handler->pool($pool);
            self::assertSame(1, $calls);
            self::assertSame([], $pool->getIps());
        }
    }
}
