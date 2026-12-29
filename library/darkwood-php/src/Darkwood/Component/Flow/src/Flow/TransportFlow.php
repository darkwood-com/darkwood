<?php

declare(strict_types=1);

namespace Flow\Flow;

use Closure;
use Exception;
use Flow\Driver\FiberDriver;
use Flow\DriverInterface;
use Flow\Exception\RuntimeException;
use Flow\FlowInterface;
use Flow\Ip;
use Generator;
use InvalidArgumentException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;
use Throwable;

/**
 * @template T1
 * @template T2
 *
 * @extends FlowDecorator<T1,T2>
 */
class TransportFlow extends FlowDecorator
{
    /**
     * @var DriverInterface<T1,T2>
     */
    private readonly DriverInterface $driver;

    /**
     * Envelopes emitted and not yet acknowledged, by transport message id.
     *
     * @var array<int|string, true>
     */
    private array $inFlight = [];

    private int $occupied = 0;
    private bool $reading = false;
    private bool $advance = false;

    /** @var null|Generator<int, Envelope> One response, suspended before fetching the next item. */
    private ?Generator $pending = null;

    /**
     * Tops the batch up again; set while a batch pull() runs (EXP-036).
     */
    private ?Closure $refill = null;

    /**
     * @param null|DriverInterface<T1,T2> $driver
     */
    public function __construct(
        private readonly FlowInterface $flow,
        private readonly ReceiverInterface $producer,
        private readonly SenderInterface $consumer,
        ?DriverInterface $driver = null
    ) {
        parent::__construct($flow);
        $this->fn(function (Envelope|RuntimeException $envelope): void {
            if ($envelope instanceof RuntimeException) {
                // A step of the decorated flow failed: keep its error as the cause instead of a TypeError.
                // The envelope is unknown here, so it is neither acked nor rejected by this stage.
                throw $envelope;
            }

            $id = $envelope->last(TransportMessageIdStamp::class)?->getId();

            try {
                $this->consumer->send(Envelope::wrap($envelope->getMessage(), array_reduce($envelope->all(), static function (array $all, array $stamps): array {
                    foreach ($stamps as $stamp) {
                        $all[] = $stamp;
                    }

                    return $all;
                }, [])));
                $this->producer->ack($envelope);
            } catch (Exception $failure) {
                try {
                    $this->producer->reject($envelope);
                } catch (Throwable $rejection) {
                    throw new RuntimeException('Transport rejection also failed: ' . $rejection->getMessage(), 0, $failure);
                }

                throw $failure;
            } finally {
                if (!$this->flow instanceof Flow && $this->occupied > 0) {
                    $this->occupied--;
                    if ($id !== null) {
                        unset($this->inFlight[$id]);
                    }
                }
            }

            // Concrete flows release through their receipt, including failures before this stage.
            if (!$this->flow instanceof Flow && $this->refill instanceof Closure) {
                ($this->refill)();
            }
        });

        $this->driver = $driver ?? new FiberDriver();
    }

    /**
     * Producer receive new incoming Ip and initialise their state.
     *
     * An envelope that is still being processed is never emitted again, even when the receiver
     * returns it again (InMemoryTransport does until it is acknowledged).
     *
     * @param int      $interval seconds between two reads of the receiver
     * @param null|int $batch    null: one get() per tick (historical behaviour); N: keep N envelopes in flight, reading on
     *                           each tick and again once half of the batch has been acknowledged (one read
     *                           then fetches several envelopes); a batch of about twice the flow's capacity keeps it busy
     *
     * The first read happens after a random fraction of the interval, so that workers started together
     * do not keep reading at the same instants
     *
     * @return Closure when called, this cleanup pull interval
     */
    public function pull(int $interval, ?int $batch = null): Closure
    {
        if ($batch !== null && $batch < 1) {
            throw new InvalidArgumentException('The batch size must be at least 1.');
        }

        $active = true;
        $refill = function () use ($batch, &$active): void {
            $this->read($batch, $active);
        };
        if ($batch === null) {
            $cancel = $this->phasedTick($interval, $refill);

            return static function () use ($cancel, &$active): void {
                $active = false;
                $cancel();
            };
        }

        // After an acknowledgement, wait until half the batch is free so that one read fetches several envelopes.
        $onSettled = function () use ($batch, $refill): void {
            if ($this->occupied <= intdiv($batch, 2)) {
                $refill();
            }
        };
        $this->refill = $onSettled;
        $cancel = $this->phasedTick($interval, $refill);

        return function () use ($cancel, $onSettled, &$active): void {
            $active = false;
            $cancel();
            if ($this->refill === $onSettled) {
                $this->refill = null;
            }
        };
    }

    /**
     * Calls $read every $interval seconds, the first time after a random fraction of the interval.
     *
     * Workers started together would otherwise read at the same instants for ever, and a receiver that
     * loses a lock to the other worker may return nothing: DoctrineReceiver on SQLite does (EXP-040, EXP-041).
     *
     * @return Closure cancels whichever tick is active
     */
    private function phasedTick(int $interval, Closure $read): Closure
    {
        $phase = max(.001, $interval * mt_rand(0, 999) / 1000);
        // Both are replaced below; $current is captured by reference so that cancelling always stops the active tick.
        $current = static function (): void {};
        $first = static function (): void {};
        $first = $this->driver->tick($phase, function () use (&$current, &$first, $interval, $read): void {
            $first();
            $current = $this->driver->tick($interval, $read);
            $read();
        });
        $current = $first;

        return static function () use (&$current): void {
            $current();
        };
    }

    /** A receiver may stop this subscription while fetching the next item. */
    private function cancelled(bool &$active): bool
    {
        return !$active;
    }

    private function read(?int $batch, bool &$active): void
    {
        if ($this->reading) {
            return;
        }
        $this->reading = true;

        try {
            // Charge the scan budget for duplicate IDs too, even on an infinite response.
            $scan = $batch === null ? PHP_INT_MAX : $batch - $this->occupied;
            $read = false;
            while ($scan > 0) {
                if ($this->cancelled($active)) {
                    break;
                }
                if (!$this->pending instanceof Generator) {
                    if ($read && $batch === null) {
                        break;
                    }
                    $read = true;
                    $this->pending = $this->response($batch === null ? null : $batch - $this->occupied);
                    $this->advance = false;
                }
                $first = !$this->advance;
                if ($this->advance) {
                    $this->pending->next();
                    $this->advance = false;
                }
                if (!$this->pending->valid()) {
                    $this->pending = null;
                    if ($first) {
                        break;
                    }

                    continue;
                }
                if ($this->cancelled($active)) {
                    break;
                }
                $this->advance = true;
                $scan--;
                $this->emit($this->pending->current());
            }
        } finally {
            if ($this->pending instanceof Generator && !$this->pending->valid()) {
                $this->pending = null;
            }
            $this->reading = false;
        }
    }

    /** @return Generator<int, Envelope> */
    private function response(?int $size): Generator
    {
        // @phpstan-ignore arguments.count
        $items = $size === null ? $this->producer->get() : $this->producer->get($size);
        foreach ($items as $item) {
            yield $item;
        }
    }

    private function emit(Envelope $envelope): void
    {
        $id = $envelope->last(TransportMessageIdStamp::class)?->getId();
        if ($id !== null && isset($this->inFlight[$id])) {
            return;
        }
        $this->occupied++;
        if ($id !== null) {
            $this->inFlight[$id] = true;
        }
        $ip = new Ip($envelope);
        $finish = function (bool $delivered) use ($id): void {
            $this->occupied--;
            if ($id !== null) {
                unset($this->inFlight[$id]);
            }
            if ($delivered && $this->refill instanceof Closure) {
                ($this->refill)();
            }
        };
        if ($this->flow instanceof Flow) {
            $this->flow->submitTracked($ip, $finish);

            return;
        }

        try {
            ($this->flow)($ip);
        } catch (Throwable $failure) {
            $finish(false);

            throw $failure;
        }
    }
}
