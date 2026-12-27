<?php

declare(strict_types=1);

namespace Flow\Test\Flow;

use ArrayObject;
use Countable;
use Flow\AsyncHandler\AsyncHandler;
use Flow\AsyncHandler\BatchAsyncHandler;
use Flow\AsyncHandler\DeferAsyncHandler;
use Flow\Driver\AmpDriver;
use Flow\Driver\FiberDriver;
use Flow\Driver\ReactDriver;
use Flow\DriverInterface;
use Flow\Event;
use Flow\Event\PoolEvent;
use Flow\Event\PopEvent;
use Flow\Event\PullEvent;
use Flow\Event\PushEvent;
use Flow\Exception\IncompleteRunException;
use Flow\Exception\LogicException as FlowLogicException;
use Flow\Exception\RuntimeException as FlowRuntimeException;
use Flow\Exception\UnhandledErrorsException;
use Flow\ExceptionInterface;
use Flow\Flow\Flow;
use Flow\FlowFactory;
use Flow\FlowInterface;
use Flow\Internal\Dispatcher;
use Flow\Ip;
use Flow\IpStrategy\BurstIpStrategy;
use Flow\IpStrategy\LinearIpStrategy;
use Flow\IpStrategy\MaxIpStrategy;
use Flow\IpStrategy\StackIpStrategy;
use Flow\IpStrategyInterface;
use Flow\Job\ClosureJob;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use React\EventLoop\StreamSelectLoop;
use ReflectionProperty;
use RuntimeException;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use TypeError;

use function is_int;

/**
 * @template T1
 * @template T2
 */
class FlowTest extends TestCase
{
    use FlowTrait;

    public function testBatchAndMaxStrategyDrainTheFinalIncompleteBatch(): void
    {
        $driver = new FiberDriver();
        $results = [];
        $flow = new Flow(
            static fn (int $value): int => $value * 2,
            null,
            new MaxIpStrategy(2),
            null,
            new BatchAsyncHandler(2),
            $driver,
        );
        $flow->fn(static function (int $value) use (&$results): void {
            $results[] = $value;
        });

        $flow(new Ip(1));
        $flow(new Ip(2));
        $flow(new Ip(3));
        $flow->await();

        sort($results);
        self::assertSame([2, 4, 6], $results);
    }

    public function testErrorJobFailurePopsOnceAndDoesNotBlockTheNextRun(): void
    {
        $driver = new FiberDriver();
        $dispatcher = new EventDispatcher();
        $popCount = 0;
        $dispatcher->addListener(Event::POP, static function (PopEvent $event) use (&$popCount): void {
            $popCount++;
        });
        $results = [];
        $flow = new Flow(
            static function (string $value): string {
                if ('bad' === $value) {
                    throw new RuntimeException('job failed');
                }

                return $value;
            },
            static function (): never {
                throw new RuntimeException('error handler failed');
            },
            new MaxIpStrategy(1),
            $dispatcher,
            new AsyncHandler(),
            $driver,
        );
        $flow->fn(static function (string $value) use (&$results): void {
            $results[] = $value;
        });
        $flow(new Ip('bad'));
        $flow(new Ip('good'));

        try {
            $flow->await();
            self::fail('The error handler exception was not propagated.');
        } catch (RuntimeException $exception) {
            self::assertSame('error handler failed', $exception->getMessage());
        }

        self::assertSame(1, $popCount);
        $flow->await();
        self::assertSame(['good'], $results);
        self::assertSame(2, $popCount);
    }

    public function testDownstreamListenerFailureDoesNotBlockTheNextRun(): void
    {
        $driver = new FiberDriver();
        $rootDispatcher = new EventDispatcher();
        $popCount = 0;
        $rootDispatcher->addListener(Event::POP, static function () use (&$popCount): void {
            $popCount++;
        });

        $downstreamDispatcher = new EventDispatcher();
        $fail = true;
        $downstreamDispatcher->addListener(Event::PUSH, static function () use (&$fail): void {
            if ($fail) {
                $fail = false;

                throw new LogicException('listener failed');
            }
        });
        $results = [];
        $downstream = new Flow(
            static function (string $value) use (&$results): void {
                $results[] = $value;
            },
            null,
            null,
            $downstreamDispatcher,
            null,
            $driver,
        );
        $flow = new Flow(
            static fn (string $value): string => $value,
            null,
            new MaxIpStrategy(1),
            $rootDispatcher,
            null,
            $driver,
        );
        $flow->fn($downstream);
        $flow(new Ip('first'));
        $flow(new Ip('second'));

        try {
            $flow->await();
            self::fail('The listener exception was not propagated.');
        } catch (LogicException $exception) {
            self::assertSame('listener failed', $exception->getMessage());
        }

        self::assertSame(1, $popCount);
        $flow->await();
        self::assertSame(['second'], $results);
        self::assertSame(2, $popCount);
    }

    public function testFailingPopListenerCannotKeepMaxStrategyAtCapacity(): void
    {
        $driver = new FiberDriver();
        $dispatcher = new EventDispatcher();
        $fail = true;
        $dispatcher->addListener(Event::POP, static function () use (&$fail): void {
            if ($fail) {
                $fail = false;

                throw new LogicException('pop listener failed');
            }
        });
        $results = [];
        $flow = new Flow(
            static function (string $value) use (&$results): void {
                $results[] = $value;
            },
            null,
            new MaxIpStrategy(1),
            $dispatcher,
            null,
            $driver,
        );
        $flow(new Ip('first'));
        $flow(new Ip('second'));

        try {
            $flow->await();
            self::fail('The POP listener exception was not propagated.');
        } catch (LogicException $exception) {
            self::assertSame('pop listener failed', $exception->getMessage());
        }

        $flow->await();
        self::assertSame(['first', 'second'], $results);
    }

    public function testJobErrorsWithoutAnErrorJobRemainHistoricalValues(): void
    {
        $received = null;
        $flow = new Flow(
            static function (): never {
                throw new RuntimeException('job failed');
            },
            null,
            null,
            null,
            null,
            new FiberDriver(),
        );
        $flow->fn(static function ($value) use (&$received): void {
            $received = $value;
        });
        $flow(new Ip());

        $flow->await();

        self::assertInstanceOf(FlowRuntimeException::class, $received);
        self::assertSame('job failed', $received->getMessage());
    }

    /**
     * @param DriverInterface<mixed,mixed> $driver
     */
    #[DataProvider('provideInfrastructureFailureDrainsActiveOperationsBeforePropagationCases')]
    public function testInfrastructureFailureDrainsActiveOperationsBeforePropagation(DriverInterface $driver): void
    {
        $rootDispatcher = new EventDispatcher();
        $pops = 0;
        $rootDispatcher->addListener(Event::POP, static function () use (&$pops): void {
            $pops++;
        });

        $downstreamDispatcher = new EventDispatcher();
        $downstreamDispatcher->addListener(Event::PUSH, static function ($event): void {
            if ('fail' === $event->getIp()->data) {
                throw new LogicException('asynchronous callback failed');
            }
        });
        $results = [];
        $downstream = new Flow(
            static function (string $value) use (&$results): void {
                $results[] = $value;
            },
            null,
            null,
            $downstreamDispatcher,
            null,
            $driver,
        );
        $flow = new Flow(
            static function (string $value) use ($driver): string {
                $driver->delay('slow' === $value ? 0.01 : 0.001);

                return $value;
            },
            null,
            new MaxIpStrategy(2),
            $rootDispatcher,
            null,
            $driver,
        );
        $flow->fn($downstream);
        $flow(new Ip('slow'));
        $flow(new Ip('fail'));

        try {
            $flow->await();
            self::fail('The callback exception was not propagated.');
        } catch (LogicException $exception) {
            self::assertSame('asynchronous callback failed', $exception->getMessage());
        }

        self::assertSame(2, $pops);
        self::assertSame([], $results);

        $flow(new Ip('after'));
        $flow->await();
        self::assertSame(3, $pops);
        self::assertSame(['after'], $results);
    }

    /**
     * @return iterable<string,array{DriverInterface<mixed,mixed>}>
     */
    public static function provideInfrastructureFailureDrainsActiveOperationsBeforePropagationCases(): iterable
    {
        yield 'FiberDriver' => [new FiberDriver()];
        yield 'AmpDriver' => [new AmpDriver()];
    }

    /**
     * @param DriverInterface<mixed,mixed> $driver
     */
    #[DataProvider('provideInfrastructureFailureDrainsActiveOperationsBeforePropagationCases')]
    public function testPullListenerFailureAlsoDrainsActiveOperations(DriverInterface $driver): void
    {
        $dispatcher = new EventDispatcher();
        $pulls = 0;
        $dispatcher->addListener(Event::PULL, static function () use (&$pulls): void {
            $pulls++;
            if (3 === $pulls) {
                throw new LogicException('pull listener failed');
            }
        });
        $pops = 0;
        $dispatcher->addListener(Event::POP, static function () use (&$pops): void {
            $pops++;
        });
        $flow = new Flow(
            static function (string $value) use ($driver): string {
                $driver->delay('first' === $value ? 0.01 : 0.005);

                return $value;
            },
            null,
            new MaxIpStrategy(2),
            $dispatcher,
            null,
            $driver,
        );
        $flow(new Ip('first'));
        $flow(new Ip('second'));

        try {
            $flow->await();
            self::fail('The PULL listener exception was not propagated.');
        } catch (LogicException $exception) {
            self::assertSame('pull listener failed', $exception->getMessage());
        }

        self::assertSame(2, $pops);
    }

    /**
     * @param DriverInterface<mixed,mixed> $driver
     */
    #[DataProvider('provideInfrastructureFailureDrainsActiveOperationsBeforePropagationCases')]
    public function testDriverSupervisesFailureBeforeHandlerStarts(DriverInterface $driver): void
    {
        $dispatcher = new EventDispatcher();
        $fail = true;
        $dispatcher->addListener(Event::ASYNC, static function () use (&$fail): void {
            if ($fail) {
                $fail = false;

                throw new LogicException('async listener failed');
            }
        });
        $pops = 0;
        $dispatcher->addListener(Event::POP, static function () use (&$pops): void {
            $pops++;
        });
        $results = [];
        $flow = new Flow(
            static fn (string $value): string => $value,
            null,
            new MaxIpStrategy(1),
            $dispatcher,
            null,
            $driver,
        );
        $flow->fn(static function (string $value) use (&$results): void {
            $results[] = $value;
        });
        $flow(new Ip('failed'));
        $flow(new Ip('preserved'));

        try {
            $flow->await();
            self::fail('The ASYNC listener exception was not propagated.');
        } catch (LogicException $exception) {
            self::assertSame('async listener failed', $exception->getMessage());
        }

        self::assertSame(1, $pops);
        $flow->await();
        self::assertSame(['preserved'], $results);
        self::assertSame(2, $pops);
    }

    /**
     * @param DriverInterface<mixed,mixed> $driver
     */
    #[DataProvider('provideInfrastructureFailureDrainsActiveOperationsBeforePropagationCases')]
    public function testDriverSupervisesFailureAfterHandlerStarts(DriverInterface $driver): void
    {
        $dispatcher = new EventDispatcher();
        $pops = 0;
        $dispatcher->addListener(Event::POP, static function () use (&$pops): void {
            $pops++;
        });
        $results = [];
        $flow = new Flow(
            static fn (string $value): string => $value,
            null,
            new MaxIpStrategy(1),
            $dispatcher,
            null,
            $driver,
        );
        $flow->fn(static function (string $value) use (&$results): void {
            $results[] = $value;
        });

        $fail = true;
        $dispatcher->addListener(Event::ASYNC, static function () use (&$fail): void {
            if ($fail) {
                $fail = false;

                throw new LogicException('late async listener failed');
            }
        });
        $flow(new Ip('failed'));
        $flow(new Ip('preserved'));

        try {
            $flow->await();
            self::fail('The late ASYNC listener exception was not propagated.');
        } catch (LogicException $exception) {
            self::assertSame('late async listener failed', $exception->getMessage());
        }

        self::assertSame(1, $pops);
        $flow->await();
        self::assertSame(['preserved'], $results);
        self::assertSame(2, $pops);
    }

    /**
     * @param IpStrategyInterface<mixed> $strategy
     * @param array<string>              $values
     * @param array<string>              $expected
     */
    #[DataProvider('provideSecondAwaitPreservesNonAdmittedIpsCases')]
    public function testSecondAwaitPreservesNonAdmittedIps(IpStrategyInterface $strategy, array $values, array $expected): void
    {
        $results = [];
        $flow = new Flow(
            static function (string $value): string {
                if ('bad' === $value) {
                    throw new RuntimeException('job failed');
                }

                return $value;
            },
            static function (): never {
                throw new LogicException('error job failed');
            },
            $strategy,
            null,
            null,
            new FiberDriver(),
        );
        $flow->fn(static function (string $value) use (&$results): void {
            $results[] = $value;
        });
        foreach ($values as $value) {
            $flow(new Ip($value));
        }

        try {
            $flow->await();
            self::fail('The error job exception was not propagated.');
        } catch (LogicException $exception) {
            self::assertSame('error job failed', $exception->getMessage());
        }

        $flow->await();
        self::assertSame($expected, $results);
    }

    /**
     * @return iterable<string,array{IpStrategyInterface<mixed>,array<string>,array<string>}>
     */
    public static function provideSecondAwaitPreservesNonAdmittedIpsCases(): iterable
    {
        yield 'linear' => [new LinearIpStrategy(), ['bad', 'one', 'two'], ['one', 'two']];
        yield 'stack' => [new StackIpStrategy(), ['one', 'two', 'bad'], ['two', 'one']];
        yield 'max' => [new MaxIpStrategy(1), ['bad', 'one', 'two'], ['one', 'two']];
    }

    /**
     * @param DriverInterface<T1,T2> $driver
     * @param array<mixed>           $jobs
     */
    #[DataProvider('provideJobCases')]
    public function testJob(DriverInterface $driver, array $jobs, int $resultNumber): void
    {
        $count = 0;
        $flow = array_reduce(
            array_map(static function ($args) use ($driver, &$count) {
                [$job, $ipStrategy, $asyncHandler] = $args;

                return new Flow(
                    $job,
                    static function (ExceptionInterface $exception) use (&$count): void {
                        $count++;
                        self::assertSame(RuntimeException::class, $exception->getPrevious()::class);
                    },
                    $ipStrategy,
                    null,
                    $asyncHandler,
                    $driver
                );
            }, $jobs),
            static fn ($flow, $flowIt) => $flow ? $flow->fn($flowIt) : $flowIt
        );
        /** @param ArrayObject<string, int> $data */
        $assertResult = static function (ArrayObject $data) use ($resultNumber, &$count): void {
            $count++;
            self::assertSame(ArrayObject::class, $data::class);
            self::assertSame($resultNumber, $data['number']);
        };
        $flow->fn($assertResult);
        $ip1 = new Ip(new ArrayObject(['number' => 0]));
        $ip2 = new Ip(new ArrayObject(['number' => 0]));
        ($flow)($ip1);
        ($flow)($ip2);

        $flow->await();

        self::assertSame(2, $count);
    }

    /**
     * @param DriverInterface<T1,T2> $driver
     * @param array<mixed>           $jobs
     */
    #[DataProvider('provideJobCases')]
    public function testTick(DriverInterface $driver, array $jobs, int $resultNumber): void
    {
        $cancel = $driver->tick(1, static function () use (&$flow): void {
            $ip = new Ip(new ArrayObject(['number' => 0]));
            ($flow)($ip); // @phpstan-ignore-line
        });

        $flow = array_reduce(
            array_map(static function ($args) use ($driver, $cancel) {
                [$job, $ipStrategy, $asyncHandler] = $args;

                return new Flow(
                    $job,
                    static function (ExceptionInterface $exception) use ($cancel): void {
                        self::assertSame(RuntimeException::class, $exception->getPrevious()::class);
                        $cancel();
                    },
                    $ipStrategy,
                    null,
                    $asyncHandler,
                    $driver
                );
            }, $jobs),
            static fn ($flow, $flowIt) => $flow ? $flow->fn($flowIt) : $flowIt
        );
        /**
         * @param ArrayObject<string, int> $data
         *
         * @return ArrayObject<string, int>
         */
        $assertResult = static function (ArrayObject $data) use ($resultNumber): ArrayObject {
            self::assertSame(ArrayObject::class, $data::class);
            self::assertSame($resultNumber, $data['number']);

            return $data;
        };
        $flow->fn($assertResult);

        $flow->fn(static function () use ($cancel): void {
            $cancel();
        });

        $flow->await();
    }

    /**
     * @return array<array<mixed>>
     */
    public static function provideJobCases(): iterable
    {
        $exception = new RuntimeException('job error');

        return self::matrix(static function (DriverInterface $driver, $strategyBuilder) use ($exception) {
            $cases = [];

            $cases['closureJob'] = [[[static function (ArrayObject $data) {
                $data['number'] = 5;

                return $data;
            }, $strategyBuilder(), new AsyncHandler()]], 5];

            $cases['classJob'] = [[[new ClosureJob(static function (ArrayObject $data) {
                $data['number'] = 6;

                return $data;
            }), $strategyBuilder(), new AsyncHandler()]], 6];

            $strategy = $strategyBuilder();
            if (!$driver instanceof FiberDriver && !$strategy instanceof MaxIpStrategy) {
                $cases['asyncJob'] = [[[static function (ArrayObject $data) use ($driver) {
                    $driver->delay(1 / 1000);
                    $data['number'] = 5;

                    return $data;
                }, $strategy, new AsyncHandler()]], 5];
            }

            $cases['exceptionJob'] = [[[static function () use ($exception): void {
                throw $exception;
            }, $strategyBuilder(), new AsyncHandler()]], 0];

            if ($driver instanceof AmpDriver || $driver instanceof ReactDriver) {
                $cases['deferJob'] = [[[static function ($args) {
                    [$data, $defer] = $args;

                    return $defer(static function ($complete) use ($data, $defer): void {
                        $data['number'] = 8;
                        $complete([$data, $defer]);
                    });
                }, $strategyBuilder(), new DeferAsyncHandler()]], 8];
            }

            $strategy = $strategyBuilder();
            if (!$strategy instanceof MaxIpStrategy) {
                $cases['batchJob'] = [[[static function (ArrayObject $data) {
                    $data['number'] = 6;

                    return $data;
                }, $strategy, new BatchAsyncHandler(2)]], 6];
            }

            return $cases;
        });
    }

    /**
     * @param DriverInterface<T1,T2> $driver
     * @param array<mixed>           $config
     */
    #[DataProvider('provideDoCases')]
    public function testDo(DriverInterface $driver, callable $callable, ?array $config, int $resultNumber): void
    {
        $ip = new Ip(new ArrayObject(['number' => 0]));
        $flow = (new FlowFactory())->create($callable, [
            ...['driver' => $driver],
            ...($config ?? []),
        ])->fn(static function (ArrayObject $data) use ($resultNumber) {
            self::assertSame(ArrayObject::class, $data::class);
            self::assertSame($resultNumber, $data['number']);

            return $data;
        });

        ($flow)($ip);

        $flow->await();
    }

    /**
     * @return array<array<mixed>>
     */
    public static function provideDoCases(): iterable
    {
        return self::matrix(static fn (DriverInterface $driver, $strategyBuilder) => [
            'simpleGenerator' => [static function () use ($driver, $strategyBuilder) {
                yield [static function (ArrayObject $data) {
                    $data['number'] = 5;

                    return $data;
                }, null, $strategyBuilder()];
                yield [static function (ArrayObject $data) use ($driver) {
                    $driver->delay(1 / 1000);
                    $data['number'] = 10;

                    return $data;
                }, null, $strategyBuilder()];
            }, null, 10],
        ]);
    }

    /**
     * Regression: a strategy wrapping MaxIpStrategy hid it from Flow, its slots were never freed and the flow hung at capacity.
     */
    public function testWrappedMaxStrategyFreesItsSlots(): void
    {
        $this->assertBoundedRun(self::passThrough(new MaxIpStrategy(2)), 2);
    }

    /**
     * Regression: the inner MaxIpStrategy of a nested pair was never released and the flow hung after its first IPs.
     */
    public function testNestedMaxStrategiesFreeTheirSlots(): void
    {
        $this->assertBoundedRun(new MaxIpStrategy(4, new MaxIpStrategy(2)), 2);
    }

    /**
     * Regression (EXP-017): a job that awaits a nested flow on the same React loop stops the outer loop;
     * await() used to return normally with most IPs never processed.
     */
    public function testAwaitReportsIPsLeftQueuedWhenTheDriverStopsEarly(): void
    {
        if (!class_exists(StreamSelectLoop::class)) {
            self::markTestSkipped('react/event-loop is required to stop the shared loop from a job');
        }

        // A private loop: stopping React's global loop mid-tick would break the React tests that run next.
        $driver = new ReactDriver(new StreamSelectLoop());
        $ran = 0;
        $flow = (new FlowFactory($driver))->create(static function () use ($driver, &$ran) {
            yield [static function (int $n) use ($driver, &$ran): int {
                $inner = (new FlowFactory($driver))->create(static function () {
                    yield static fn (int $x): int => $x;
                });
                $inner(new Ip(0));
                $inner->await();
                $ran++;

                return $n;
            }, null, new MaxIpStrategy(1)];
        });
        for ($i = 0; $i < 6; $i++) {
            $flow(new Ip($i));
        }

        try {
            $flow->await();
            self::fail('await() returned although IPs were never processed');
        } catch (IncompleteRunException $exception) {
            self::assertLessThan(6, $ran);
            self::assertGreaterThan(0, $exception->getPending());
            self::assertLessThanOrEqual(6 - $ran, $exception->getPending(), 'only IPs that never ran are reported');
        }
    }

    /**
     * Regression (EXP-043): one strategy instance given to two stages kept a single queue, so each stage
     * pulled the other's IPs; depending on the driver this exhausted memory, never returned, or passed data
     * to the wrong job without any error. The pipeline is now refused when it is built, also when the shared
     * instance is wrapped by another strategy (EXP-044).
     */
    public function testAStrategyOrDispatcherSharedBetweenStagesIsRefused(): void
    {
        $strategy = new MaxIpStrategy(2);

        try {
            (new FlowFactory())->create(static function () use ($strategy) {
                yield [static fn (int $n): int => $n, null, $strategy];
                yield [static fn (int $n): int => $n, null, $strategy];
            });
            self::fail('a strategy shared by two stages was accepted');
        } catch (FlowLogicException $exception) {
            self::assertStringContainsString('reuses the IP strategy Flow\IpStrategy\MaxIpStrategy of stage 0', $exception->getMessage());
        }

        // EXP-044: an inner strategy shared by two wrappers holds the queue as well.
        $inner = new LinearIpStrategy();

        try {
            (new FlowFactory())->create(static function () use ($inner) {
                yield [static fn (int $n): int => $n, null, new MaxIpStrategy(2, $inner)];
                yield [static fn (int $n): int => $n, null, new MaxIpStrategy(3, $inner)];
            });
            self::fail('an inner strategy shared by two stages was accepted');
        } catch (FlowLogicException $exception) {
            self::assertStringContainsString('reuses the IP strategy Flow\IpStrategy\LinearIpStrategy of stage 0', $exception->getMessage());
        }

        $dispatcher = new EventDispatcher();
        $this->expectException(FlowLogicException::class);
        $this->expectExceptionMessage('reuses the event dispatcher of stage 0');
        (new FlowFactory())->create(static function () use ($dispatcher) {
            yield [static fn (int $n): int => $n, null, null, $dispatcher];
            yield [static fn (int $n): int => $n, null, null, $dispatcher];
        });
    }

    /**
     * EXP-034: the IPs reported by IncompleteRunException resume on the next await(), each job running
     * once and each result delivered once, including an IP whose job ended while the loop was stopping.
     */
    public function testAwaitResumesExactlyOnceAfterAnEarlyStop(): void
    {
        if (!class_exists(StreamSelectLoop::class)) {
            self::markTestSkipped('react/event-loop is required to stop the shared loop from a job');
        }

        $driver = new ReactDriver(new StreamSelectLoop());
        $runs = array_fill(0, 6, 0);
        $delivered = array_fill(0, 6, 0);
        $nest = true;
        $flow = (new FlowFactory($driver))->create(static function () use ($driver, &$runs, &$delivered, &$nest) {
            yield [static function (int $n) use ($driver, &$runs, &$nest): int {
                $runs[$n]++;
                if ($nest) { // @phpstan-ignore if.alwaysTrue (set to false by reference before the second await)
                    $inner = (new FlowFactory($driver))->create(static function () {
                        yield static fn (int $x): int => $x;
                    });
                    $inner(new Ip(0));
                    $inner->await();
                }

                return $n;
            }, null, new BurstIpStrategy(2)];
            yield static function (int $n) use (&$delivered): void {
                $delivered[$n]++;
            };
        });
        for ($i = 0; $i < 6; $i++) {
            $flow(new Ip($i));
        }

        try {
            $flow->await();
            self::fail('await() returned although IPs were never processed');
        } catch (IncompleteRunException) {
        }
        $nest = false;
        $flow->await();

        self::assertSame(array_fill(0, 6, 1), $runs);
        self::assertSame(array_fill(0, 6, 1), $delivered);
    }

    /**
     * Regression found by the lifecycle model (EXP-015): an outer MaxIpStrategy re-queues the IPs it cannot
     * take after the inner BurstIpStrategy counted them; counting them again on the next pull leaked slots.
     */
    public function testOuterMaxStrategyDoesNotLeakInnerBurstSlots(): void
    {
        $burst = new BurstIpStrategy(3);
        $this->assertBoundedRun(new MaxIpStrategy(2, $burst), 2);
        self::assertSame(0, (new ReflectionProperty($burst, 'active'))->getValue($burst));
    }

    /**
     * Regression: a POP listener failing before BurstIpStrategy kept its slot taken and the next run hung.
     */
    public function testFailingPopListenerCannotKeepBurstStrategyAtCapacity(): void
    {
        $dispatcher = new EventDispatcher();
        $fail = true;
        $dispatcher->addListener(Event::POP, static function () use (&$fail): void {
            if ($fail) {
                $fail = false;

                throw new LogicException('pop listener failed');
            }
        });
        $results = [];
        $flow = new Flow(
            static function (string $value) use (&$results): void {
                $results[] = $value;
            },
            null,
            new BurstIpStrategy(1),
            $dispatcher,
            null,
            new FiberDriver(),
        );
        $flow(new Ip('first'));
        $flow(new Ip('second'));

        try {
            $flow->await();
            self::fail('The POP listener exception was not propagated.');
        } catch (LogicException $exception) {
            self::assertSame('pop listener failed', $exception->getMessage());
        }

        $flow->await();
        self::assertSame(['first', 'second'], $results);
    }

    /**
     * New API (strict mode): job errors that reach the end are reported after every IP ran, with the stage that raised them.
     */
    public function testStrictModeReportsUnhandledErrorsAfterTheRun(): void
    {
        $results = [];
        $flow = $this->failingEveryOther(['strict' => true], $results);

        try {
            $flow->await();
            self::fail('Unhandled errors were not reported.');
        } catch (UnhandledErrorsException $exception) {
            self::assertSame(2, $exception->getTotal());
            self::assertFalse($exception->isTruncated());
            self::assertSame([0, 0], array_column($exception->getErrors(), 'stage'));
            self::assertSame('odd 1', $exception->getPrevious()?->getMessage());
        }
        self::assertSame([0, 2], $results);

        $flow(new Ip(2));
        $flow->await();
        self::assertSame([0, 2, 2], $results);
    }

    /**
     * New API: the callback sees each unhandled error as it happens; without strict, await() keeps the historical contract.
     */
    public function testUnhandledErrorCallbackKeepsTheHistoricalContract(): void
    {
        $results = [];
        $seen = [];
        $flow = $this->failingEveryOther(['onUnhandledError' => static function (FlowRuntimeException $error, int $stage) use (&$seen): void {
            $seen[] = [$stage, $error->getMessage()];
        }], $results);

        $flow->await();

        self::assertSame([[0, 'odd 1'], [0, 'odd 3']], $seen);
        self::assertSame([0, 2], $results);
    }

    /**
     * Regression (EXP-018): a typed stage that receives an error value raises a TypeError; the report used
     * to show that TypeError at the last stage instead of the error that started the cascade.
     */
    public function testStrictModeReportsTheErrorThatStartedATypedCascade(): void
    {
        $causes = [];
        $flow = (new FlowFactory())->create(static function () {
            yield static function (int $n): int {
                if ($n === 1) {
                    throw new LogicException('no customer');
                }

                return $n;
            };
            yield static fn (int $n): int => $n * 10;
            yield static function (int $n): int {
                if ($n === 20) {
                    throw new LogicException('above the limit');
                }

                return $n;
            };
        }, ['strict' => true, 'onUnhandledError' => static function (FlowRuntimeException $error, int $stage, ?FlowRuntimeException $cause = null) use (&$causes): void {
            $causes[] = [$stage, $cause?->getMessage()];
        }]);
        foreach ([0, 1, 2] as $n) {
            $flow(new Ip($n));
        }

        try {
            $flow->await();
            self::fail('strict mode must report the errors');
        } catch (UnhandledErrorsException $exception) {
            $errors = $exception->getErrors();
            usort($errors, static fn (array $a, array $b): int => $a['stage'] <=> $b['stage']);
            self::assertSame(0, $errors[0]['stage']);
            self::assertSame('no customer', $errors[0]['cause']?->getMessage());
            self::assertInstanceOf(TypeError::class, $errors[0]['error']->getPrevious(), 'the error value itself is unchanged');
            self::assertSame(2, $errors[1]['stage'], 'an error a typed stage raises itself keeps its own stage');
            self::assertNull($errors[1]['cause']);
            self::assertSame('above the limit', $errors[1]['error']->getMessage());
        }
        sort($causes);
        self::assertSame([[0, 'no customer'], [2, null]], $causes);
    }

    /**
     * New API: an errorJob consumes the error, and an infrastructure failure still wins over unhandled job errors.
     */
    public function testStrictModeIgnoresHandledErrorsAndLetsFailuresWin(): void
    {
        $handled = 0;
        $flow = (new FlowFactory(new FiberDriver()))->create(static function () use (&$handled) {
            yield [static function (int $value): int {
                if ($value === 1) {
                    throw new RuntimeException('handled');
                }

                return $value;
            }, static function () use (&$handled): void {
                $handled++;
            }];
        }, ['strict' => true]);
        $flow(new Ip(0));
        $flow(new Ip(1));
        $flow->await();
        self::assertSame(1, $handled);

        $flow = (new FlowFactory(new FiberDriver()))->create(static function () {
            yield [static function (int $value): int {
                throw new RuntimeException('unhandled');
            }];
            yield [static fn ($value) => $value, static function (): never {
                throw new LogicException('error job failed');
            }];
        }, ['strict' => true]);
        $flow(new Ip(0));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('error job failed');
        $flow->await();
    }

    /**
     * The guard against a shared strategy now reflects each strategy class once and skips properties whose
     * type cannot hold a strategy (EXP-106: building and awaiting a small pipeline had become 8 % slower).
     * A custom wrapper that keeps its inner strategy in an untyped or a concretely typed property is still seen.
     */
    public function testCustomWrappersAreStillSeenByTheSharedStrategyGuard(): void
    {
        $inner = new LinearIpStrategy();
        $untyped = new class($inner) extends LinearIpStrategy {
            /** @var mixed */
            public $inner;

            public function __construct(mixed $inner)
            {
                parent::__construct();
                $this->inner = $inner;
            }
        };
        $concrete = new class($inner) extends LinearIpStrategy {
            /**
             * @param LinearIpStrategy<mixed> $inner
             */
            public function __construct(public readonly LinearIpStrategy $inner)
            {
                parent::__construct();
            }
        };

        $this->expectException(FlowLogicException::class);
        $this->expectExceptionMessage('reuses the IP strategy Flow\IpStrategy\LinearIpStrategy of stage 0');
        (new FlowFactory())->create(static function () use ($untyped, $concrete) {
            yield [static fn (int $n): int => $n, null, $untyped];
            yield [static fn (int $n): int => $n, null, $concrete];
        });
    }

    /**
     * A wrapper may keep its inner strategy in a property typed by another interface that the strategy also
     * implements; the guard must still see it (EXP-107: the first type filter of EXP-106 skipped such
     * properties, so a strategy shared through them was accepted).
     */
    public function testAStrategyHeldThroughAnotherInterfaceIsStillSeen(): void
    {
        $inner = new class extends LinearIpStrategy implements Countable {
            public function count(): int
            {
                return 0;
            }
        };
        $wrapper = new class($inner) extends LinearIpStrategy {
            public function __construct(public readonly Countable $inner)
            {
                parent::__construct();
            }
        };

        $this->expectException(FlowLogicException::class);
        $this->expectExceptionMessage('reuses the IP strategy');
        (new FlowFactory())->create(static function () use ($inner, $wrapper) {
            yield [static fn (int $n): int => $n, null, $inner];
            yield [static fn (int $n): int => $n, null, $wrapper];
        });
    }

    /**
     * The guard indexes the stages by strategy and dispatcher instead of comparing each new stage with every
     * earlier one, which made building a 256-stage pipeline 3.8 times slower (EXP-112). A strategy of the root
     * stage reused far down the pipeline is still refused, and the message names the root stage.
     */
    public function testAStrategyOfTheRootStageReusedLaterIsRefused(): void
    {
        $strategy = new LinearIpStrategy();
        $flow = new Flow(static fn (int $n): int => $n, null, $strategy);
        for ($i = 0; $i < 4; $i++) {
            $flow = $flow->fn(static fn (int $n): int => $n);
        }

        $this->expectException(FlowLogicException::class);
        $this->expectExceptionMessage('Stage 5 reuses the IP strategy Flow\IpStrategy\LinearIpStrategy of stage 0');
        $flow->fn([static fn (int $n): int => $n, null, $strategy]);
    }

    /**
     * @param IpStrategyInterface<int> $strategy
     */
    private function assertBoundedRun(IpStrategyInterface $strategy, int $capacity): void
    {
        $driver = new FiberDriver();
        $active = 0;
        $peak = 0;
        $done = [];
        $flow = new Flow(
            static function (int $value) use ($driver, &$active, &$peak, &$done): void {
                $peak = max($peak, ++$active);
                $driver->delay(.001);
                $active--;
                $done[] = $value;
            },
            null,
            $strategy,
            null,
            null,
            $driver,
        );
        for ($i = 0; $i < 8; $i++) {
            $flow(new Ip($i));
        }
        $flow->await();

        sort($done);
        self::assertSame(range(0, 7), $done);
        self::assertSame($capacity, $peak);
    }

    /**
     * A decorator like a user's metrics or tracing wrapper: it relays every event to the strategy it wraps.
     *
     * @param IpStrategyInterface<int> $inner
     *
     * @return IpStrategyInterface<int>
     */
    private static function passThrough(IpStrategyInterface $inner): IpStrategyInterface
    {
        return new class($inner) implements IpStrategyInterface {
            private readonly Dispatcher|EventDispatcherInterface $dispatcher;

            /** @param IpStrategyInterface<int> $inner */
            public function __construct(IpStrategyInterface $inner)
            {
                $this->dispatcher = Dispatcher::create();
                $this->dispatcher->addSubscriber($inner);
            }

            public static function getSubscribedEvents(): array
            {
                return [Event::PUSH => 'push', Event::PULL => 'pull', Event::POP => 'pop', Event::POOL => 'pool'];
            }

            /** @param PushEvent<int> $event */
            public function push(PushEvent $event): void
            {
                $this->dispatcher->dispatch($event, Event::PUSH);
            }

            /** @param PullEvent<int> $event */
            public function pull(PullEvent $event): void
            {
                foreach ($this->dispatcher->dispatch(new PullEvent(), Event::PULL)->getIps() as $ip) {
                    $event->addIp($ip);
                }
            }

            /** @param PopEvent<int> $event */
            public function pop(PopEvent $event): void
            {
                $this->dispatcher->dispatch($event, Event::POP);
            }

            public function pool(PoolEvent $event): void
            {
                $this->dispatcher->dispatch($event, Event::POOL);
            }
        };
    }

    /**
     * @param array<string, mixed> $config
     * @param list<int>            $results
     *
     * @return FlowInterface<mixed>
     */
    private function failingEveryOther(array $config, array &$results): FlowInterface
    {
        $flow = (new FlowFactory(new FiberDriver()))->create(static function () use (&$results) {
            yield [static function (int $value): int {
                if ($value % 2 === 1) {
                    throw new RuntimeException("odd {$value}");
                }

                return $value;
            }];
            yield [static function ($value) use (&$results) {
                if (is_int($value)) {
                    $results[] = $value;
                }

                return $value;
            }];
        }, $config);
        for ($i = 0; $i < 4; $i++) {
            $flow(new Ip($i));
        }

        return $flow;
    }
}
