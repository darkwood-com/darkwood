<?php

declare(strict_types=1);

namespace Flow\Test;

use Fiber;
use Flow\Driver\FiberDriver;
use Flow\Driver\StreamSelectDriver;
use Flow\Exception\UnhandledErrorsException;
use Flow\FlowFactory;
use Flow\Ip;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A step given as an array lost its own driver: FlowFactory put its own (null, hence FiberDriver)
 * after it, and a positional driver (index 5) made PHP throw "Named parameter $driver overwrites
 * previous argument" (EXP-094). StreamSelectDriver runs jobs outside any Fiber, which shows which
 * driver ran them.
 */
final class FlowFactoryTest extends TestCase
{
    public function testStepArrayKeepsItsOwnDriver(): void
    {
        $driver = new StreamSelectDriver();
        $inFiber = [];
        $job = static function (int $n) use (&$inFiber): int {
            $inFiber[] = Fiber::getCurrent() !== null;

            return $n;
        };
        $flow = (new FlowFactory())->create(static function () use ($job, $driver) {
            yield ['job' => $job, 'driver' => $driver];
        });
        $flow(new Ip(1));
        $flow->await();

        self::assertSame([false], $inFiber);
    }

    public function testPositionalStepArrayAcceptsADriver(): void
    {
        $driver = new StreamSelectDriver();
        $inFiber = [];
        $job = static function (int $n) use (&$inFiber): int {
            $inFiber[] = Fiber::getCurrent() !== null;

            return $n;
        };
        $flow = (new FlowFactory())->create(static function () use ($job, $driver) {
            yield [$job, null, null, null, null, $driver];
        });
        $flow(new Ip(1));
        $flow->await();

        self::assertSame([false], $inFiber);
    }

    /**
     * A positional step driver together with a driver in the factory config threw "Named parameter $driver
     * overwrites previous argument" (EXP-095); positional entries are now named, and the config wins.
     */
    public function testPositionalStepDriverWithAConfigDriver(): void
    {
        $inFiber = [];
        $job = static function (int $n) use (&$inFiber): int {
            $inFiber[] = Fiber::getCurrent() !== null;

            return $n;
        };
        $flow = (new FlowFactory())->create(static function () use ($job) {
            yield [$job, null, null, null, null, new FiberDriver()];
        }, ['driver' => new StreamSelectDriver()]);
        $flow(new Ip(1));
        $flow->await();

        self::assertSame([false], $inFiber);
    }

    /**
     * JobInterface declares an untyped __invoke(), so a job object implementing it receives error values and
     * strict mode cannot see them (A-049). A typed invokable passed as a first-class callable keeps its
     * parameter type through the factory (EXP-093, EXP-094).
     */
    public function testTypedInvokableThroughTheFactoryIsCheckedByStrictMode(): void
    {
        $collector = new class {
            /** @var list<int> */
            public array $values = [];

            public function __invoke(int $value): void
            {
                $this->values[] = $value;
            }
        };
        $flow = (new FlowFactory())->create(static function () use ($collector) {
            yield static function (int $n): int {
                if ($n === 2) {
                    throw new RuntimeException('cannot price item 2');
                }

                return $n * 10;
            };
            yield $collector(...);
        }, ['strict' => true]);
        foreach ([1, 2, 3] as $n) {
            $flow(new Ip($n));
        }

        try {
            $flow->await();
            self::fail('strict mode should report the rejected error value');
        } catch (UnhandledErrorsException $exception) {
            self::assertSame(1, $exception->getTotal());
        }
        self::assertSame([10, 30], $collector->values);
    }
}
