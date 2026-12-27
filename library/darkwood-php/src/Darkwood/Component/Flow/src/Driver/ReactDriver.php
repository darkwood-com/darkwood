<?php

declare(strict_types=1);

namespace Flow\Driver;

use Closure;
use Flow\DriverInterface;
use Flow\Event;
use Flow\Event\PullEvent;
use Flow\Exception\RuntimeException;
use Flow\JobInterface;
use React\EventLoop\Loop;
use React\EventLoop\LoopInterface;
use React\EventLoop\TimerInterface;
use React\Promise\Deferred;
use React\Promise\Promise;
use RuntimeException as NativeRuntimeException;
use Throwable;

use function function_exists;
use function React\Async\async;
use function React\Async\delay;

/**
 * @template TArgs
 * @template TReturn
 *
 * @implements DriverInterface<TArgs,TReturn>
 */
class ReactDriver implements DriverInterface
{
    use DriverTrait;

    /**
     * While waiting, the loop wakes at least this often. Event loops sleep in stream_select(),
     * which the OS may end up to half the timeout late (macOS: 5 ms late for 10 ms); short idle
     * wakes keep timers within ~0.5 ms for ~2 % CPU (EXP-031: 10 ms gave 5 ms of lateness).
     */
    private const float IDLE_WAKE = 0.002;

    private int $ticks = 0;

    /**
     * Reschedules the loop of the running await(): called when a job ends or a timer fires, so an
     * idle loop waits for an event instead of re-queuing itself on every pass (EXP-030).
     */
    private ?Closure $wake = null;

    private LoopInterface $eventLoop;

    public function __construct(?LoopInterface $eventLoop = null)
    {
        if (!function_exists('React\Async\async')) {
            throw new NativeRuntimeException('ReactPHP is not loaded. Suggest install it with composer require react/event-loop.');
        }

        $this->eventLoop = $eventLoop ?? Loop::get();
    }

    public function async(Closure|JobInterface $callback): Closure
    {
        return static function (...$args) use ($callback) {
            return async(static function () use ($callback, $args) {
                try {
                    return $callback(...$args, ...($args = []));
                } catch (Throwable $exception) {
                    return new RuntimeException($exception->getMessage(), $exception->getCode(), $exception);
                }
            })();
        };
    }

    /**
     * @return Promise<TReturn>
     */
    public function defer(Closure $callback): Promise
    {
        $deferred = new Deferred();

        try {
            $callback(static function ($return) use ($deferred): void {
                $deferred->resolve($return);
            }, static function ($fn, $next): void {
                $fn($next);
            });
        } catch (Throwable $exception) {
            $deferred->resolve(new RuntimeException($exception->getMessage(), $exception->getCode(), $exception));
        }

        return $deferred->promise();
    }

    public function await(array &$stream): void
    {
        // Replaced by the real loop below; captured by reference so that $wake can schedule it.
        $loop = static function (): void {};
        $scheduled = false;
        $idleTimer = null;
        $finished = false;
        $wake = function () use (&$loop, &$scheduled): void {
            if (!$scheduled) {
                $scheduled = true;
                $this->eventLoop->futureTick($loop);
            }
        };
        $settled = static function (callable $then) use ($wake): Closure {
            return static function (mixed $value) use ($then, $wake): void {
                try {
                    $then($value);
                } finally {
                    $wake();
                }
            };
        };

        $async = function (Closure|JobInterface $job) use ($settled): Closure {
            return function (mixed $data) use ($job, $settled): Closure {
                $async = $this->async($job);

                $promise = $async($data);

                return static function ($then) use ($promise, $settled): void {
                    $promise->then($settled($then));
                };
            };
        };

        $defer = function (Closure|JobInterface $job) use ($settled): Closure {
            return function ($then) use ($job, $settled): void {
                $promise = $this->defer($job);
                $promise->then($settled($then));
            };
        };

        $loop = function () use (&$stream, $async, $defer, &$scheduled, &$idleTimer, $wake, &$finished): void {
            if ($finished) { // @phpstan-ignore if.alwaysFalse (set by reference in await()'s finally)
                // Scheduled by a job that ended after this await() returned: the shared event
                // loop may now run another await(), which this stale pass must not stop.
                return;
            }
            $scheduled = false;
            $admitted = false;
            foreach ($stream['dispatchers'] as $index => $dispatcher) {
                $nextIps = $dispatcher->dispatch(new PullEvent(), Event::PULL)->getIps();
                foreach ($nextIps as $nextIp) {
                    $admitted = true;
                    $job = $stream['fnFlows'][$index]['job'];

                    $event = $this->createAsyncEvent($stream, $async, $defer, $job, $nextIp, $index);
                    $this->dispatchAsyncEvent($stream['dispatchers'][$index], $event);
                }
            }

            if ($this->countIps($stream['dispatchers']) > 0 || $this->ticks > 0) {
                if ($admitted) {
                    $wake();
                } else {
                    // Nothing could start: wait for a job to end or a timer to fire. The idle timer
                    // covers strategies that free capacity over time rather than on completion.
                    $idleTimer ??= $this->eventLoop->addTimer(self::IDLE_WAKE, static function () use (&$idleTimer, $wake): void {
                        $idleTimer = null;
                        $wake();
                    });
                }
            } else {
                $this->eventLoop->stop();
            }
        };

        $previousWake = $this->wake;
        $this->wake = $wake;

        try {
            $wake();
            $this->eventLoop->run();
        } finally {
            $finished = true;
            $this->wake = $previousWake;
            if ($idleTimer instanceof TimerInterface) {
                $this->eventLoop->cancelTimer($idleTimer);
            }
        }
    }

    public function delay(float $seconds): void
    {
        // The loop wakes about 0.5 ms late (macOS timer leeway): wait until 1 ms before the
        // deadline, then yield to the loop until it passes, so other jobs keep running (EXP-062; margin from EXP-064).
        $deadline = hrtime(true) / 1_000_000_000 + $seconds;
        if ($seconds > 0.001) {
            delay($seconds - 0.001);
        }
        while (hrtime(true) / 1_000_000_000 < $deadline) {
            delay(0);
        }
    }

    public function tick($interval, Closure $callback): Closure
    {
        $this->ticks++;
        $timer = $this->eventLoop->addPeriodicTimer($interval, function () use ($callback): void {
            try {
                $callback();
            } finally {
                $this->wake?->__invoke();
            }
        });

        return function () use ($timer): void {
            $this->eventLoop->cancelTimer($timer);
            $this->ticks--;
            $this->wake?->__invoke();
        };
    }
}
