<?php

declare(strict_types=1);

namespace Flow\Test\Flow;

use Closure;
use DomainException;
use Fiber;
use Flow\AsyncHandler\BatchAsyncHandler;
use Flow\Driver\FiberDriver;
use Flow\Driver\StreamSelectDriver;
use Flow\Event;
use Flow\Event\PopEvent;
use Flow\Event\PullEvent;
use Flow\Exception\LogicException;
use Flow\Exception\UnhandledErrorsException;
use Flow\Flow\Flow;
use Flow\Flow\TransportFlow;
use Flow\Ip;
use Flow\IpStrategy\BurstIpStrategy;
use Flow\IpStrategy\MaxIpStrategy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class AdmissionTest extends TestCase
{
    #[DataProvider('provideAdmissionAndReuseCases')]
    public function testAdmissionAndReuse(int $limit, string $fault): void
    {
        $dispatcher = new EventDispatcher();
        $nested = new EventDispatcher();
        $driver = $fault === 'second' ? new StreamSelectDriver() : new FiberDriver();
        $strategy = match ($fault) {
            'max' => new MaxIpStrategy($limit),
            'inner', 'innerPop' => new MaxIpStrategy($limit, new BurstIpStrategy($limit), $nested),
            default => new BurstIpStrategy($limit),
        };
        if ($fault === 'earlyPop') {
            $dispatcher->addListener(Event::PULL, static function (PullEvent $event) use ($dispatcher): void {
                foreach ($event->getIps() as $ip) {
                    $dispatcher->dispatch(new PopEvent($ip), Event::POP);
                }
            }, -10);
        }
        $results = [];
        $active = $peak = $pulls = 0;
        $listener = null;
        $cause = new DomainException('aborted pull');
        $dispatcher->addListener(Event::PULL, static function () use (&$pulls, $fault, $cause): void {
            if (++$pulls > 60) {
                self::fail('Admission stalled');
            }
            if ($fault === 'second' && $pulls === 2) {
                throw $cause;
            }
        }, 20);
        $observer = $fault === 'inner' || $fault === 'innerPop' ? $nested : $dispatcher;
        if ($fault === 'pull' || $fault === 'inner') {
            $listener = static function (PullEvent $event) use ($cause): void {
                if ($event->getIps() !== []) {
                    throw $cause;
                }
            };
            $observer->addListener(Event::PULL, $listener, -10);
        }
        if ($fault === 'pop' || $fault === 'innerPop' || $fault === 'async') {
            $listener = static function ($event): void {
                $event->stopPropagation();
            };
            $observer->addListener($fault === 'async' ? Event::ASYNC : Event::POP, $listener, 10);
        }
        $flow = new Flow(static function (int $id) use (&$results, &$peak, &$active, $driver): void {
            $peak = max($peak, ++$active);
            if ($driver instanceof FiberDriver) {
                for ($step = 0; $step < 4; $step++) {
                    Fiber::suspend();
                }
            }
            $results[] = $id;
            $active--;
        }, null, $strategy, $dispatcher, null, $driver);
        $ip = new Ip(1);
        $repeat = $fault === 'repeat' || $fault === 'max' || $fault === 'earlyPop';
        for ($i = 1; $i <= ($repeat ? 6 : $limit); $i++) {
            $flow($repeat ? $ip : new Ip($i));
        }
        $error = null;

        try {
            $flow->await();
        } catch (DomainException|LogicException $exception) {
            $error = $exception;
        }
        if ($fault === 'pull' || $fault === 'inner' || $fault === 'second') {
            self::assertSame($cause, $error);
            self::assertSame([], $results);
        } elseif ($fault === 'async') {
            self::assertInstanceOf(LogicException::class, $error);
            self::assertSame([], $results);
        } else {
            self::assertNull($error);
            self::assertCount($repeat ? 6 : $limit, $results);
        }
        self::assertLessThanOrEqual($limit, $peak);
        if ($listener !== null) {
            $observer->removeListener(match ($fault) {
                'async' => Event::ASYNC,
                'pop', 'innerPop' => Event::POP,
                default => Event::PULL,
            }, $listener);
        }
        $peak = 0;
        $results = [];
        $flow(new Ip(7));
        $flow->await();
        self::assertSame([7], $results);
        $results = [];
        for ($i = 1; $i <= $limit; $i++) {
            $flow($i === 1 ? $ip : new Ip($i));
        }
        $flow->await();
        sort($results);
        self::assertSame(range(1, $limit), $results);
        if ($driver instanceof FiberDriver) {
            self::assertSame($limit, $peak);
        }
    }

    /** @return iterable<array{int,string}> */
    public static function provideAdmissionAndReuseCases(): iterable
    {
        foreach ([1, 2, 3] as $limit) {
            foreach (['pull', 'inner', 'second', 'async', 'pop', 'innerPop', 'repeat', 'max', 'earlyPop'] as $fault) {
                yield "{$fault}-{$limit}" => [$limit, $fault];
            }
        }
    }

    public function testFailedEnvelopeDoesNotKeepTheOnlyLocalReadSlot(): void
    {
        $driver = new class extends FiberDriver {
            public Closure $read;

            public function tick(float $interval, Closure $callback): Closure
            {
                $this->read = $callback;

                return static function (): void {};
            }
        };
        $source = new InMemoryTransport();
        $target = new InMemoryTransport();
        $cause = new DomainException('first attempt');
        $flow = new Flow(static function (Envelope $envelope) use ($cause): Envelope {
            static $first = true;
            if ($first) {
                $first = false;

                throw $cause;
            }

            return $envelope;
        }, driver: $driver, strict: true);
        $transport = new TransportFlow($flow, $source, $target, $driver);
        $source->send(new Envelope(new stdClass()));
        $stop = $transport->pull(1, 1);
        ($driver->read)();

        try {
            $transport->await();
            self::fail('Expected failure');
        } catch (UnhandledErrorsException $error) {
            while ($error->getPrevious() !== null) {
                $error = $error->getPrevious();
            }
            self::assertSame($cause, $error);
        }
        self::assertCount(0, $source->getAcknowledged());
        self::assertCount(0, $source->getRejected());
        ($driver->read)();
        $transport->await();
        $stop();
        self::assertCount(1, $target->getSent());
        self::assertCount(1, $source->getAcknowledged());
    }

    public function testObserverCannotFinishAnActiveJobOrLeaveABatchBehind(): void
    {
        foreach ([null, new BatchAsyncHandler(3)] as $batch) {
            $dispatcher = new EventDispatcher();
            $cause = new DomainException('late observer');
            $log = [];
            $listener = static function () use ($cause): never {
                throw $cause;
            };
            $dispatcher->addListener(Event::ASYNC, $listener, -1);
            $dispatcher->addListener(Event::POP, static function () use (&$log): void {
                $log[] = 'pop';
            });
            $flow = new Flow(static function (int $id) use (&$log): void {
                Fiber::suspend();
                $log[] = $id;
            }, null, new BurstIpStrategy(1), $dispatcher, $batch);
            $flow(new Ip(1));

            try {
                $flow->await();
                self::fail('Expected observer failure');
            } catch (DomainException $error) {
                self::assertSame($cause, $error);
            }
            self::assertSame($batch === null ? [1, 'pop'] : ['pop'], $log);
            $dispatcher->removeListener(Event::ASYNC, $listener);
            $log = [];
            $flow(new Ip(7));
            $flow->await();
            self::assertSame([7, 'pop'], $log);
        }
    }
}
