<?php

declare(strict_types=1);

declare(ticks=1000);

namespace Flow\Driver;

use Closure;
use Fiber;
use Flow\DriverInterface;
use Flow\Event;
use Flow\Event\PullEvent;
use Flow\Exception\RuntimeException;
use Flow\Ip;
use Flow\JobInterface;
use InvalidArgumentException;
use Throwable;

use function count;
use function min;
use function spl_object_id;
use function usleep;

/**
 * @template TArgs
 * @template TReturn
 *
 * @implements DriverInterface<TArgs,TReturn>
 */
class FiberDriver implements DriverInterface
{
    use DriverTrait;

    /**
     * Longest idle sleep. A strategy may wait for its own clock in PULL (a receiver polled once a second), a
     * deadline the loop does not know: each pull is then late by up to this value, and the lateness adds up
     * (EXP-115). 20 ms keeps that lateness small for about 0.2 % of a core when idle (EXP-116).
     */
    private const float MAX_SLEEP = 0.02;

    /**
     * The OS may wake a sleeper late by up to half the requested time (macOS timer leeway: 5 ms
     * late for a 10 ms sleep), so the loop sleeps half of what remains and spins the last
     * millisecond (EXP-031).
     */
    private const float SPIN_BELOW = 0.001;

    /**
     * @var array<mixed>
     */
    private array $ticks = [];

    private int $nextTickId = 0;

    /**
     * Deadline of each fiber parked in delay(), by fiber object id: the loop does not resume it
     * earlier, and sleeps when every pending fiber is parked (EXP-028).
     *
     * @var array<int, float>
     */
    private array $wakeAt = [];

    public function async(Closure|JobInterface $callback): Closure
    {
        return static function (...$args) use ($callback): Fiber {
            return new Fiber(static function () use ($callback, $args) {
                try {
                    return $callback(...$args);
                } catch (Throwable $exception) {
                    return new RuntimeException($exception->getMessage(), $exception->getCode(), $exception);
                }
            });
        };
    }

    public function defer(Closure $callback): mixed
    {
        $fiber = new Fiber(static function () use ($callback): void {
            try {
                $callback(static function ($result): void {
                    Fiber::suspend($result);
                }, static function ($fn, $next): void {
                    $fn($next);
                });
            } catch (Throwable $exception) {
                Fiber::suspend(new RuntimeException($exception->getMessage(), $exception->getCode(), $exception));
            }
        });

        return $fiber->start();
    }

    public function await(array &$stream): void
    {
        $hasFailure = $stream['hasFailure'] ?? static fn (): bool => false;
        $reportFailure = $stream['reportFailure'] ?? static function (Throwable $exception): never {
            throw $exception;
        };

        $async = function ($isTick) use (&$fiberDatas): Closure {
            return function (Closure|JobInterface $job) use (&$fiberDatas, $isTick): Closure {
                return function (mixed $data) use (&$fiberDatas, $isTick, $job): Closure {
                    $async = $this->async($job);

                    $fiber = $async($data);
                    $fiber->start();

                    $next = static function ($return): void {};

                    $fiberDatas[] = [
                        'fiber' => $fiber,
                        'next' => static function ($return) use (&$next): void {
                            $next($return); // @phpstan-ignore expr.resultUnused
                        },
                    ];

                    return static function (Closure $callback) use ($isTick, &$next): void {
                        if ($isTick === false) {
                            $next = static function ($return) use ($callback): void {
                                $callback($return);
                            };
                        }
                    };
                };
            };
        };

        $defer = static function ($isTick) use (&$fiberDatas): Closure {
            return static function (Closure|JobInterface $job) use ($isTick, &$fiberDatas): Closure {
                return static function (Closure $next) use ($isTick, $job, &$fiberDatas): void {
                    $fiber = new Fiber(static function () use ($isTick, $job, $next): void {
                        try {
                            $job(static function ($return) use ($isTick, $next): void {
                                if ($isTick === false) {
                                    $next($return);
                                }
                            }, static function ($fn, $next): void {
                                $fn($next);
                            });
                        } catch (Throwable $exception) {
                            // Complete the IP with the error value, otherwise it never ends and await() waits forever (EXP-077).
                            if ($isTick === false) {
                                $next(new RuntimeException($exception->getMessage(), $exception->getCode(), $exception));
                            }
                        }
                    });

                    $fiber->start();

                    $fiberDatas[] = [
                        'fiber' => $fiber,
                        'next' => static function ($return): void {}, /*function ($return) use ($isTick, $next) {
                            if ($isTick === false) {
                                $next($return);
                            }
                        },*/
                    ];
                };
            };
        };

        $fiberDatas = [];
        do {
            $now = $this->monotonicTime();
            $admitted = false;
            foreach ($this->ticks as $id => [
                'interval' => $interval,
                'nextRun' => $nextRun,
                'callback' => $callback,
            ]) {
                if ($hasFailure() || $now < $nextRun) {
                    continue;
                }

                do {
                    $nextRun += $interval;
                } while ($nextRun <= $now);
                $this->ticks[$id]['nextRun'] = $nextRun;

                $ip = new Ip();
                $async(true)($callback)($ip->data);
            }

            if (!$hasFailure()) {
                foreach ($stream['dispatchers'] as $index => $dispatcher) {
                    try {
                        $nextIps = $dispatcher->dispatch(new PullEvent(), Event::PULL)->getIps();
                    } catch (Throwable $exception) {
                        $reportFailure($exception);

                        break;
                    }

                    foreach ($nextIps as $nextIp) {
                        $admitted = true;
                        $event = $this->createAsyncEvent($stream, static function (Closure|JobInterface $job) use ($async): Closure {
                            return $async(false)($job);
                        }, static function (Closure|JobInterface $job) use ($defer): Closure {
                            return $defer(false)($job);
                        }, $stream['fnFlows'][$index]['job'], $nextIp, $index);
                        $this->dispatchAsyncEvent($stream['dispatchers'][$index], $event);
                    }
                }
            }

            foreach ($fiberDatas as $i => $fiberData) { // @phpstan-ignore-line see https://github.com/phpstan/phpstan/issues/11468
                try {
                    if (!$fiberData['fiber']->isTerminated() && $fiberData['fiber']->isSuspended()) {
                        if (($this->wakeAt[spl_object_id($fiberData['fiber'])] ?? 0.0) > $now) {
                            continue;
                        }
                        $fiberData['fiber']->resume();
                    } else {
                        $data = $fiberData['fiber']->getReturn();
                        $fiberData['next']($data);
                        unset($fiberDatas[$i]);
                    }
                } catch (Throwable $exception) {
                    $reportFailure($exception);
                    unset($fiberDatas[$i]);
                }
            }

            if ($hasFailure()) {
                if (!$this->hasPendingFibers($fiberDatas)) {
                    break;
                }

                continue;
            }

            if (!$admitted) {
                $this->sleepUntilNextDeadline($fiberDatas);
            }
        } while ($this->countIps($stream['dispatchers']) > 0 || count($this->ticks) > 0);
    }

    public function delay(float $seconds): void
    {
        $deadline = $this->monotonicTime() + $seconds;
        $fiber = Fiber::getCurrent();
        if (!$fiber instanceof Fiber) {
            while (($remaining = $deadline - $this->monotonicTime()) > 0) {
                if ($remaining > self::SPIN_BELOW) {
                    usleep((int) ($remaining / 2 * 1_000_000));
                }
            }

            return;
        }

        $id = spl_object_id($fiber);
        $this->wakeAt[$id] = $deadline;

        try {
            while ($this->monotonicTime() < $deadline) {
                Fiber::suspend();
            }
        } finally {
            unset($this->wakeAt[$id]);
        }
    }

    public function tick(float $interval, Closure $callback): Closure
    {
        if ($interval <= 0) {
            throw new InvalidArgumentException('The timer interval must be greater than zero.');
        }

        $i = $this->nextTickId++;
        $this->ticks[$i] = [
            'interval' => $interval,
            'nextRun' => $this->monotonicTime() + $interval,
            'callback' => $callback,
        ];
        $cancelled = false;

        return function () use ($i, &$cancelled): void {
            if ($cancelled) {
                return;
            }

            $cancelled = true;
            unset($this->ticks[$i]);
        };
    }

    /**
     * Sleep until the nearest delay or tick deadline, only when every pending fiber is parked in
     * delay(): a fiber suspended for another reason expects to be resumed on the next pass.
     *
     * @param array<mixed> $fiberDatas
     */
    private function sleepUntilNextDeadline(array $fiberDatas): void
    {
        $now = $this->monotonicTime();
        $next = null;
        foreach ($fiberDatas as $fiberData) {
            $fiber = $fiberData['fiber'];
            if ($fiber->isTerminated() || !$fiber->isSuspended()) {
                return;
            }
            $wakeAt = $this->wakeAt[spl_object_id($fiber)] ?? null;
            if ($wakeAt === null || $wakeAt <= $now) {
                return;
            }
            $next = $next === null ? $wakeAt : min($next, $wakeAt);
        }
        foreach ($this->ticks as $tick) {
            $next = $next === null ? $tick['nextRun'] : min($next, $tick['nextRun']);
        }
        if ($next === null || $next - $now <= self::SPIN_BELOW) {
            return;
        }

        usleep((int) (min(($next - $now) / 2, self::MAX_SLEEP) * 1_000_000));
    }

    private function monotonicTime(): float
    {
        return hrtime(true) / 1_000_000_000;
    }

    /**
     * @param array<mixed> $fiberDatas
     */
    private function hasPendingFibers(array $fiberDatas): bool
    {
        return [] !== $fiberDatas;
    }
}
