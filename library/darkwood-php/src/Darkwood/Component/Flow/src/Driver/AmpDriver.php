<?php

declare(strict_types=1);

namespace Flow\Driver;

use Amp\DeferredFuture;
use Amp\Future;
use Closure;
use Flow\DriverInterface;
use Flow\Event;
use Flow\Event\PullEvent;
use Flow\Exception\RuntimeException;
use Flow\JobInterface;
use Revolt\EventLoop;
use Revolt\EventLoop\Driver;
use RuntimeException as NativeRuntimeException;
use Throwable;

use function Amp\async;
use function Amp\delay;
use function function_exists;

/**
 * @template TArgs
 * @template TReturn
 *
 * @implements DriverInterface<TArgs,TReturn>
 */
class AmpDriver implements DriverInterface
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

    public function __construct(?Driver $driver = null)
    {
        if (!function_exists('Amp\async')) {
            throw new NativeRuntimeException('Amp is not loaded. Suggest install it with composer require amphp/amp.');
        }

        if ($driver instanceof Driver) {
            EventLoop::setDriver($driver);
        }
    }

    /**
     * @return Closure(TArgs): Future<TReturn>
     */
    public function async(Closure|JobInterface $callback): Closure
    {
        return static function (...$args) use ($callback): Future {
            return async(static function (Closure|JobInterface $callback, array $args) {
                try {
                    return $callback(...$args, ...($args = []));
                } catch (Throwable $exception) {
                    return new RuntimeException($exception->getMessage(), $exception->getCode(), $exception);
                }
            }, $callback, $args);
        };
    }

    /**
     * @return Future<TReturn>
     */
    public function defer(Closure $callback): Future
    {
        $deferred = new DeferredFuture();

        EventLoop::queue(static function () use ($callback, $deferred): void {
            try {
                $callback(static function ($return) use ($deferred): void {
                    $deferred->complete($return);
                }, static function ($fn, $next): void {
                    $fn($next);
                });
            } catch (Throwable $exception) {
                $deferred->complete(new RuntimeException($exception->getMessage(), $exception->getCode(), $exception));
            }
        });

        return $deferred->getFuture();
    }

    public function await(array &$stream): void
    {
        $inFlight = 0;
        // Replaced by the real loop below; captured by reference so that $wake can schedule it.
        $loop = static function (): void {};
        $scheduled = false;
        $idleTimer = null;
        $finished = false;
        $wake = static function () use (&$loop, &$scheduled): void {
            if (!$scheduled) {
                $scheduled = true;
                EventLoop::defer($loop);
            }
        };
        $async = function (Closure|JobInterface $job) use (&$inFlight, &$stream, $wake): Closure {
            return function (mixed $data) use ($job, &$inFlight, &$stream, $wake): Closure {
                $async = $this->async($job);

                $inFlight++;
                $future = $async($data);

                return static function (Closure $map) use ($future, &$inFlight, &$stream, $wake): void {
                    $future->map(static function (mixed $value) use ($map): null {
                        $map($value);

                        return null;
                    })->catch(static function (Throwable $exception) use (&$stream): void {
                        ($stream['reportFailure'])($exception);
                    })->finally(static function () use (&$inFlight, $wake): void {
                        $inFlight--;
                        $wake();
                    })->ignore();
                };
            };
        };

        $defer = function (Closure|JobInterface $job) use (&$inFlight, &$stream, $wake): Closure {
            return function (Closure $map) use ($job, &$inFlight, &$stream, $wake): void {
                $inFlight++;
                $future = $this->defer($job);
                $future->map(static function (mixed $value) use ($map): null {
                    $map($value);

                    return null;
                })->catch(static function (Throwable $exception) use (&$stream): void {
                    ($stream['reportFailure'])($exception);
                })->finally(static function () use (&$inFlight, $wake): void {
                    $inFlight--;
                    $wake();
                })->ignore();
            };
        };

        $loop = function () use (&$stream, $async, $defer, &$inFlight, &$scheduled, &$idleTimer, $wake, &$finished): void {
            if ($finished) { // @phpstan-ignore if.alwaysFalse (set by reference in await()'s finally)
                // Scheduled by a job that ended after this await() returned: the shared event
                // loop may now run another await(), which this stale pass must not stop.
                return;
            }
            $scheduled = false;
            $admitted = false;
            if (!($stream['hasFailure'])()) {
                foreach ($stream['dispatchers'] as $index => $dispatcher) {
                    try {
                        $nextIps = $dispatcher->dispatch(new PullEvent(), Event::PULL)->getIps();
                    } catch (Throwable $exception) {
                        ($stream['reportFailure'])($exception);

                        break;
                    }

                    foreach ($nextIps as $nextIp) {
                        $admitted = true;
                        $job = $stream['fnFlows'][$index]['job'];
                        $event = $this->createAsyncEvent($stream, $async, $defer, $job, $nextIp, $index);
                        $this->dispatchAsyncEvent($stream['dispatchers'][$index], $event);
                    }
                }
            }

            if (($stream['hasFailure'])() && $inFlight === 0) {
                EventLoop::getDriver()->stop();
            } elseif ($inFlight > 0 || $this->countIps($stream['dispatchers']) > 0 || $this->ticks > 0) {
                if ($admitted) {
                    $wake();
                } else {
                    // Nothing could start: wait for a job to end or a timer to fire. The idle timer
                    // covers strategies that free capacity over time rather than on completion.
                    $idleTimer ??= EventLoop::delay(self::IDLE_WAKE, static function () use (&$idleTimer, $wake): void {
                        $idleTimer = null;
                        $wake();
                    });
                }
            } else {
                EventLoop::getDriver()->stop();
            }
        };

        $previousWake = $this->wake;
        $this->wake = $wake;

        try {
            $wake();
            EventLoop::run();
        } finally {
            $finished = true;
            $this->wake = $previousWake;
            if ($idleTimer !== null) {
                EventLoop::cancel($idleTimer);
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

    public function tick(float $interval, Closure $callback): Closure
    {
        $this->ticks++;
        $tickId = EventLoop::repeat($interval, function () use ($callback): void {
            try {
                $callback();
            } finally {
                $this->wake?->__invoke();
            }
        });

        return function () use ($tickId): void {
            EventLoop::cancel($tickId);
            $this->ticks--;
            $this->wake?->__invoke();
        };
    }
}
