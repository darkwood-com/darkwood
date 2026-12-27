<?php

declare(strict_types=1);

/*
 * Follow every input through queued → admitted → finished and fail on an impossible transition.
 *
 *   php examples/lifecycle-check.php
 *
 * Prototype. LifecycleStrategy decorates an IP strategy without changing Flow's core. It records
 * when each IP is pushed (queued), handed to a job (admitted) and popped (finished), and throws
 * when an IP is admitted twice, finished without being admitted, or left unfinished, or when more
 * IPs are admitted at once than the declared capacity. A deliberately broken strategy that hands
 * the same IP out twice shows what a violation report looks like. States are kept per IP object
 * (WeakMap), so a finished IP's memory is released and a new IP never inherits its state; counters
 * still detect an IP that was pushed and never finished. state($ip) answers "where is this IP?".
 * A strategy that never frees its slots makes the flow wait forever; watch($driver, $stall) turns
 * that into a LifecycleViolation thrown by await() when no IP moved for $stall seconds. Choose
 * $stall above the longest job: a job that runs longer while nothing else moves is reported too.
 * The watch ends once every IP the stage received is finished, so start it after feeding the flow.
 * It checks every $every seconds, so await() may return up to $every seconds after the last IP
 * finished (on 30,000 empty jobs: +1 % with 5 ms, +10 % with 50 ms, all of it waiting time).
 */

use Flow\Driver\FiberDriver;
use Flow\DriverInterface;
use Flow\Event;
use Flow\Event\PoolEvent;
use Flow\Event\PopEvent;
use Flow\Event\PullEvent;
use Flow\Event\PushEvent;
use Flow\FlowFactory;
use Flow\Internal\Dispatcher;
use Flow\Ip;
use Flow\IpStrategy\BurstIpStrategy;
use Flow\IpStrategy\LinearIpStrategy;
use Flow\IpStrategy\MaxIpStrategy;
use Flow\IpStrategy\StackIpStrategy;
use Flow\IpStrategyInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

require getenv('FLOW_AUTOLOAD') ?: dirname(__DIR__) . '/vendor/autoload.php';

final class LifecycleViolation extends LogicException {}

/**
 * @implements IpStrategyInterface<mixed>
 */
final class LifecycleStrategy implements IpStrategyInterface
{
    public int $peakAdmitted = 0;

    private int $admitted = 0;

    private int $pushed = 0;

    private int $finished = 0;

    private int $lastMove;

    private ?string $stalled = null;

    /** @var WeakMap<Ip<mixed>, string> */
    private WeakMap $states;

    private readonly Dispatcher|EventDispatcherInterface $dispatcher;

    /** @param IpStrategyInterface<mixed> $inner */
    public function __construct(private readonly IpStrategyInterface $inner, private readonly ?int $capacity = null)
    {
        $this->dispatcher = Dispatcher::create();
        $this->dispatcher->addSubscriber($inner);
        $this->states = new WeakMap();
        $this->lastMove = hrtime(true);
    }

    public static function getSubscribedEvents(): array
    {
        return [Event::PUSH => 'push', Event::PULL => 'pull', Event::POP => 'pop', Event::POOL => 'pool'];
    }

    /** @param PushEvent<mixed> $event */
    public function push(PushEvent $event): void
    {
        $ip = $event->getIp();
        if (!isset($this->states[$ip])) {
            $this->states[$ip] = 'queued';
            $this->pushed++;
            $this->lastMove = hrtime(true);
        }
        $this->dispatcher->dispatch($event, Event::PUSH);
    }

    /** @param PullEvent<mixed> $event */
    public function pull(PullEvent $event): void
    {
        if ($this->stalled !== null) {
            throw new LifecycleViolation($this->stalled);
        }
        foreach ($this->dispatcher->dispatch(new PullEvent(), Event::PULL)->getIps() as $ip) {
            $this->move($ip, 'queued', 'admitted');
            $this->peakAdmitted = max($this->peakAdmitted, ++$this->admitted);
            if ($this->capacity !== null && $this->admitted > $this->capacity) {
                throw new LifecycleViolation("{$this->admitted} IPs admitted at once for a capacity of {$this->capacity}.");
            }
            $event->addIp($ip);
        }
    }

    /** @param PopEvent<mixed> $event */
    public function pop(PopEvent $event): void
    {
        $this->move($event->getIp(), 'admitted', 'finished');
        $this->admitted--;
        $this->finished++;
        $this->dispatcher->dispatch($event, Event::POP);
    }

    public function pool(PoolEvent $event): void
    {
        $this->dispatcher->dispatch($event, Event::POOL);
    }

    /**
     * Fails the run when no IP moved for $stall seconds while some are unfinished.
     *
     * @param DriverInterface<mixed, mixed> $driver the flow's driver
     *
     * @return Closure stops watching
     */
    public function watch(DriverInterface $driver, float $stall, float $every = .05): Closure
    {
        // $cancel is captured by reference so that the tick can stop itself.
        $cancel = static function (): void {};
        $cancel = $driver->tick($every, function () use (&$cancel, $stall): void {
            $open = $this->pushed - $this->finished;
            if ($open === 0) {
                $cancel();

                return;
            }
            $idle = (hrtime(true) - $this->lastMove) / 1e9;
            if ($idle > $stall) {
                $cancel();
                // Exceptions thrown in a tick are dropped by FiberDriver and the stream drivers:
                // report the stall from the next pull, which every driver passes to await().
                $this->stalled = sprintf('No IP moved for %.2f s: %d unfinished, %d admitted.', $idle, $open, $this->admitted);
            }
        });

        return static function () use (&$cancel): void {
            $cancel();
        };
    }

    /**
     * queued, admitted or finished; null for an IP this stage never received.
     *
     * @param Ip<mixed> $ip
     */
    public function state(Ip $ip): ?string
    {
        return $this->states[$ip] ?? null;
    }

    public function assertAllFinished(): void
    {
        $open = $this->pushed - $this->finished;
        if ($open > 0) {
            $states = [];
            foreach ($this->states as $state) {
                if ($state !== 'finished') {
                    $states[] = $state;
                }
            }

            throw new LifecycleViolation("{$open} of {$this->pushed} IPs never finished" . ($states === [] ? ' (no longer referenced: lost)' : ': ' . implode(', ', array_unique($states))) . '.');
        }
    }

    /** @param Ip<mixed> $ip */
    private function move(Ip $ip, string $from, string $to): void
    {
        $state = $this->states[$ip] ?? 'unknown';
        if ($state !== $from) {
            throw new LifecycleViolation(sprintf('IP %s cannot go from %s to %s (expected %s).', var_export($ip->data, true), $state, $to, $from));
        }
        $this->states[$ip] = $to;
        $this->lastMove = hrtime(true);
    }
}

/**
 * Deliberately broken: hands out the first IP a second time.
 *
 * @extends LinearIpStrategy<mixed>
 */
final class DuplicatingStrategy extends LinearIpStrategy
{
    /** @var null|Ip<mixed> */
    private ?Ip $first = null;

    public function pull(PullEvent $event): void
    {
        parent::pull($event);
        foreach ($event->getIps() as $ip) {
            $this->first ??= $ip;
        }
        if ($this->first !== null && $event->getIps() === []) {
            $event->addIp($this->first);
            $this->first = null;
        }
    }
}

$cases = [
    'linear' => [static fn () => new LinearIpStrategy(), null],
    'stack' => [static fn () => new StackIpStrategy(), null],
    'burst 4' => [static fn () => new BurstIpStrategy(4), 4],
    'max 3' => [static fn () => new MaxIpStrategy(3), 3],
    'broken: same IP twice' => [static fn () => new DuplicatingStrategy(), null],
];

foreach ($cases as $name => [$inner, $capacity]) {
    $driver = new FiberDriver();
    $lifecycle = new LifecycleStrategy($inner(), $capacity);
    $done = 0;
    $flow = (new FlowFactory($driver))->create(static function () use ($driver, $lifecycle, &$done) {
        yield [static function (int $n) use ($driver, &$done): int {
            $driver->delay(.001);
            $done++;

            return $n;
        }, null, $lifecycle];
    });

    try {
        for ($i = 0; $i < 12; $i++) {
            $flow(new Ip($i));
        }
        $flow->await();
        $lifecycle->assertAllFinished();
        printf("%-22s ok: 12 IPs queued → admitted → finished once, peak admitted %d, jobs run %d\n", $name, $lifecycle->peakAdmitted, $done);
    } catch (LifecycleViolation $violation) {
        printf("%-22s VIOLATION: %s (jobs run %d)\n", $name, $violation->getMessage(), $done);
    }
}

// The second stage receives IPs created while earlier ones are released: a long run must stay clean.
$lifecycle = new LifecycleStrategy(new LinearIpStrategy());
$flow = (new FlowFactory(new FiberDriver()))->create(static function () use ($lifecycle) {
    yield static fn (int $n): int => $n;
    yield [static fn (int $n): int => $n, null, $lifecycle];
});
for ($i = 0; $i < 2000; $i++) {
    $flow(new Ip($i));
}

try {
    $flow->await();
    $lifecycle->assertAllFinished();
    printf("%-22s ok: 2000 IPs finished once\n", 'second stage, 2000 IPs');
} catch (LifecycleViolation $violation) {
    printf("%-22s VIOLATION: %s\n", 'second stage, 2000 IPs', $violation->getMessage());
}

// A strategy that never frees its slots: without watch() this run would wait forever.
$driver = new FiberDriver();
$lifecycle = new LifecycleStrategy(new class(2) extends MaxIpStrategy {
    public function pop(PopEvent $event): void {}
});
$flow = (new FlowFactory($driver))->create(static function () use ($lifecycle) {
    yield [static fn (int $n): int => $n, null, $lifecycle];
});
for ($i = 0; $i < 6; $i++) {
    $flow(new Ip($i));
}
$lifecycle->watch($driver, .2);

try {
    $flow->await();
    printf("%-22s ok\n", 'stuck: max never frees');
} catch (LifecycleViolation $violation) {
    printf("%-22s VIOLATION: %s\n", 'stuck: max never frees', $violation->getMessage());
}
