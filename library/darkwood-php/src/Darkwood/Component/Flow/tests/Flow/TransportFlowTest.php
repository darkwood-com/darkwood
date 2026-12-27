<?php

declare(strict_types=1);

namespace Flow\Test\Flow;

use ArrayObject;
use Closure;
use DomainException;
use Flow\Driver\FiberDriver;
use Flow\DriverInterface;
use Flow\Exception\UnhandledErrorsException;
use Flow\Flow\Flow;
use Flow\Flow\TransportFlow;
use Flow\Ip;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Throwable;

use function count;

/**
 * @template T1
 * @template T2
 */
class TransportFlowTest extends TestCase
{
    use FlowTrait;

    /**
     * EXP-074: re-enabled (it was skipped as "temporarily disabled"). As written it could only hang:
     * its jobs expected the message while TransportFlow emits envelopes, its stop step came after
     * TransportFlow's own void step, and a no-op error job hid both TypeErrors (EXP-072, EXP-073).
     * Failures now end the pull and fail the test instead of keeping the loop alive.
     *
     * @param DriverInterface<T1,T2> $driver
     * @param array<mixed>           $jobs
     */
    #[DataProvider('provideJobsCases')]
    public function testJobs(DriverInterface $driver, array $jobs, int $resultNumber): void
    {
        $errors = [];
        $seen = [];
        /** @var Closure(): void $stop replaced once the pull is started */
        $stop = static function (): void {};
        $flow = null;
        foreach ($jobs as [$job, $ipStrategy]) {
            $step = new Flow($job, static function (Throwable $error) use (&$errors, &$stop): void {
                $errors[] = $error;
                $stop();
            }, $ipStrategy, null, null, $driver);
            $flow = $flow === null ? $step : $flow->fn($step);
        }
        self::assertInstanceOf(Flow::class, $flow);
        $flow->fn(static function (Envelope $envelope) use (&$seen, &$stop): Envelope {
            $message = $envelope->getMessage();
            self::assertInstanceOf(ArrayObject::class, $message);
            $seen[] = $message['number'];
            $stop();

            return $envelope;
        });

        $producer = new InMemoryTransport();
        $consumer = new InMemoryTransport();
        $transport = new TransportFlow($flow, $producer, $consumer, $driver);
        $cancelPull = $transport->pull(1);
        $cancelGuard = $driver->tick(5, static function () use (&$stop, &$errors): void {
            $errors[] = new DomainException('no envelope reached the end of the flow within 5 s');
            $stop();
        });
        $stop = static function () use ($cancelPull, &$cancelGuard): void {
            $cancelPull();
            $cancelGuard();
        };
        $producer->send(new Envelope(new ArrayObject(['number' => 0])));

        $transport->await();

        self::assertSame([], array_map(static fn (Throwable $e): string => ($e->getPrevious() ?? $e)->getMessage(), $errors));
        self::assertSame([$resultNumber], $seen);
        self::assertCount(1, $consumer->getSent());
        self::assertCount(1, $producer->getAcknowledged());
    }

    /**
     * @return array<array<mixed>>
     */
    public static function provideJobsCases(): iterable
    {
        return self::matrix(static fn (DriverInterface $driver, $strategyBuilder) => [
            'job' => [[[static function (Envelope $envelope): Envelope {
                $envelope->getMessage()['number'] = 1;

                return $envelope;
            }, $strategyBuilder()]], 1],
            'asyncJob' => [[[static function (Envelope $envelope) use ($driver): Envelope {
                $driver->delay(1 / 1000);
                $envelope->getMessage()['number'] = 5;

                return $envelope;
            }, $strategyBuilder()]], 5],
        ]);
    }

    /**
     * TransportFlow had no running test. A failing step of the decorated flow must keep its cause and
     * leave the envelope unacknowledged (in flight) rather than turn into a silent TypeError.
     */
    public function testDecoratedFailureKeepsItsCauseAndLeavesTheEnvelopeInFlight(): void
    {
        $driver = new FiberDriver();
        $flow = new Flow(static function (Envelope $envelope): Envelope {
            if ($envelope->getMessage()['id'] === 1) {
                throw new DomainException('handler failed');
            }

            return $envelope;
        }, null, null, null, null, $driver, strict: true);
        $source = new InMemoryTransport();
        $target = new InMemoryTransport();
        $transport = new TransportFlow($flow, $source, $target, $driver);
        $source->send(new Envelope(new ArrayObject(['id' => 0])));
        $source->send(new Envelope(new ArrayObject(['id' => 1])));
        foreach ($source->get(2) as $envelope) {
            $transport(new Ip($envelope));
        }

        try {
            $transport->await();
            self::fail('The decorated failure was not reported.');
        } catch (UnhandledErrorsException $exception) {
            self::assertSame(0, $exception->getErrors()[0]['stage']);
            self::assertSame('handler failed', $exception->getErrors()[0]['error']->getMessage());
        }

        self::assertCount(1, $target->getSent());
        self::assertCount(1, $source->getAcknowledged());
        self::assertCount(0, $source->getRejected());
    }

    /**
     * Regression (EXP-021): InMemoryTransport returns an envelope until it is acknowledged, so a job longer
     * than the pull interval made the next tick emit it again and the target received it twice.
     */
    public function testEnvelopeStillProcessingIsNotEmittedAgain(): void
    {
        [$driver, $source, $target, $transport] = $this->slowTransport(3);
        $cancel = $transport->pull(1);
        $this->stopWhenDelivered($driver, $target, 3, $cancel);
        $transport->await();

        self::assertCount(3, $target->getSent());
        self::assertCount(3, $source->getAcknowledged());
    }

    /**
     * EXP-021: with a batch, each tick reads until that many envelopes are in flight instead of one per tick.
     */
    public function testBatchKeepsSeveralEnvelopesInFlight(): void
    {
        [$driver, $source, $target, $transport, $peak] = $this->slowTransport(6);
        $cancel = $transport->pull(1, 3);
        $this->stopWhenDelivered($driver, $target, 6, $cancel);
        $transport->await();

        self::assertCount(6, $target->getSent());
        self::assertSame(3, $peak->count, 'three envelopes processed at once');
    }

    /**
     * EXP-036: a batch is topped up as soon as an envelope is acknowledged, not at the next tick;
     * reading only on ticks capped the throughput at one batch per interval.
     */
    public function testBatchIsRefilledWithoutWaitingForTheNextTick(): void
    {
        $driver = new FiberDriver();
        $flow = new Flow(static function (Envelope $envelope) use ($driver): Envelope {
            $driver->delay(.02);

            return $envelope;
        }, null, null, null, null, $driver);
        $source = new InMemoryTransport();
        $target = new InMemoryTransport();
        for ($i = 0; $i < 12; $i++) {
            $source->send(new Envelope(new ArrayObject(['id' => $i])));
        }
        $transport = new TransportFlow($flow, $source, $target, $driver);
        $started = hrtime(true);
        $cancelPull = $transport->pull(1, 2);
        $elapsed = null;
        $cancelWatch = null;
        $cancelWatch = $driver->tick(.005, static function () use (&$cancelWatch, &$elapsed, $target, $cancelPull, $started): void {
            if (count($target->getSent()) >= 12 || hrtime(true) - $started > 10_000_000_000) {
                $elapsed = (hrtime(true) - $started) / 1e9;
                $cancelPull();
                $cancelWatch();
            }
        });
        $transport->await();

        self::assertCount(12, $target->getSent());
        self::assertCount(12, $source->getAcknowledged());
        // The first read waits for the first tick (1 s); reading on ticks only would take 6 s.
        self::assertLessThan(2.5, $elapsed);
    }

    /**
     * EXP-041: the first read happens at a random fraction of the interval, then every interval, so that
     * workers started together do not keep competing for the receiver at the same instants; cancelling
     * before the first read stops it.
     */
    public function testFirstReadHappensAtARandomPhaseThenEveryInterval(): void
    {
        $phases = [];
        for ($worker = 0; $worker < 4; $worker++) {
            $driver = new FiberDriver();
            $source = new InMemoryTransport();
            /** @var ArrayObject<int, float> $reads */
            $reads = new ArrayObject();
            $started = hrtime(true);
            $receiver = new class($source, $reads, $started) implements ReceiverInterface {
                /**
                 * @param ArrayObject<int, float> $reads
                 */
                public function __construct(private InMemoryTransport $inner, private ArrayObject $reads, private int $started) {}

                public function get(): iterable
                {
                    $this->reads[] = (hrtime(true) - $this->started) / 1e9;

                    return $this->inner->get();
                }

                public function ack(Envelope $envelope): void {}

                public function reject(Envelope $envelope): void {}
            };
            $flow = new Flow(static fn (Envelope $envelope): Envelope => $envelope, null, null, null, null, $driver);
            $transport = new TransportFlow($flow, $receiver, new InMemoryTransport(), $driver);
            $cancelPull = $transport->pull(1);
            $cancelWatch = null;
            $cancelWatch = $driver->tick(.01, static function () use (&$cancelWatch, $reads, $cancelPull): void {
                if (count($reads) >= 2) {
                    $cancelPull();
                    $cancelWatch();
                }
            });
            $transport->await();

            self::assertLessThan(1.05, $reads[0], 'first read within the first interval');
            self::assertEqualsWithDelta(1.0, $reads[1] - $reads[0], .05, 'then one read per interval');
            $phases[] = $reads[0];
        }
        self::assertGreaterThan(.02, max($phases) - min($phases), 'four workers do not share the same phase');

        $driver = new FiberDriver();
        $source = new InMemoryTransport();
        $source->send(new Envelope(new ArrayObject(['id' => 1])));
        $target = new InMemoryTransport();
        $transport = new TransportFlow(new Flow(static fn (Envelope $envelope): Envelope => $envelope, null, null, null, null, $driver), $source, $target, $driver);
        $transport->pull(1)();
        $transport->await();
        self::assertCount(0, $target->getSent(), 'cancelled before the first read');
    }

    /**
     * @return array{FiberDriver<mixed, mixed>, InMemoryTransport, InMemoryTransport, TransportFlow<mixed, mixed>, object{count: int}}
     */
    private function slowTransport(int $messages): array
    {
        // Ticks a hundred times faster, so that pull(1) waits 10 ms; each job lasts three ticks.
        $driver = new class extends FiberDriver {
            public function tick(float $interval, Closure $callback): Closure
            {
                return parent::tick($interval / 100, $callback);
            }
        };
        $peak = new class {
            public int $count = 0;
            public int $active = 0;
        };
        $flow = new Flow(static function (Envelope $envelope) use ($driver, $peak): Envelope {
            $peak->count = max($peak->count, ++$peak->active);
            $driver->delay(.03);
            $peak->active--;

            return $envelope;
        }, null, null, null, null, $driver);
        $source = new InMemoryTransport();
        $target = new InMemoryTransport();
        for ($i = 0; $i < $messages; $i++) {
            $source->send(new Envelope(new ArrayObject(['id' => $i])));
        }

        return [$driver, $source, $target, new TransportFlow($flow, $source, $target, $driver), $peak];
    }

    /**
     * @param FiberDriver<mixed, mixed> $driver
     */
    private function stopWhenDelivered(FiberDriver $driver, InMemoryTransport $target, int $expected, Closure $cancelPull): void
    {
        $cancelWatch = null;
        $started = hrtime(true);
        $cancelWatch = $driver->tick(.5, static function () use (&$cancelWatch, $target, $expected, $cancelPull, $started): void {
            // Waits a few more ticks after delivery so that a duplicate would have time to arrive.
            if (count($target->getSent()) >= $expected && hrtime(true) - $started > 300_000_000 || hrtime(true) - $started > 5_000_000_000) {
                $cancelPull();
                $cancelWatch();
            }
        });
    }
}
