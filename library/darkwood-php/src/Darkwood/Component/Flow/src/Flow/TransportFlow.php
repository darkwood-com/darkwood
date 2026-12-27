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
use InvalidArgumentException;
use stdClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;
use Throwable;

use function count;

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
     * Envelopes emitted and not yet acknowledged or rejected, by transport message id.
     *
     * @var array<int|string, object>
     */
    private array $inFlight = [];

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
                if ($id !== null) {
                    unset($this->inFlight[$id]);
                }
            }

            // A slot is free: read now instead of waiting for the next tick.
            if ($this->refill instanceof Closure) {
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
     *                           each tick and again once half of the batch has been acknowledged or rejected (one read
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

        if ($batch === null) {
            return $this->phasedTick($interval, function (): void {
                $this->emitNew($this->producer->get());
            });
        }

        $refill = function () use ($batch): void {
            // Receivers that ignore the requested size return their default; read again while new envelopes come.
            for ($reads = 0; $reads < $batch && count($this->inFlight) < $batch; $reads++) {
                // The size is the `int $fetchSize` that Symfony receivers accept before the interface declares it.
                // @phpstan-ignore arguments.count
                if ($this->emitNew($this->producer->get($batch - count($this->inFlight))) === 0) {
                    break;
                }
            }
        };
        // After an acknowledgement, wait until half the batch is free so that one read fetches several envelopes.
        $onSettled = function () use ($batch, $refill): void {
            if (count($this->inFlight) <= intdiv($batch, 2)) {
                $refill();
            }
        };
        $this->refill = $onSettled;
        $cancel = $this->phasedTick($interval, $refill);

        return function () use ($cancel, $onSettled): void {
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

    /**
     * @param iterable<Envelope> $envelopes
     *
     * @return int number of envelopes emitted
     */
    private function emitNew(iterable $envelopes): int
    {
        $emitted = 0;
        foreach ($envelopes as $envelope) {
            $id = $envelope->last(TransportMessageIdStamp::class)?->getId();
            if ($id !== null) {
                if (isset($this->inFlight[$id])) {
                    continue;
                }
                $token = $this->inFlight[$id] = new stdClass();
            }
            $emitted++;
            $ip = new Ip($envelope);
            if ($id !== null && $this->flow instanceof Flow) {
                $this->flow->submitTracked($ip, function () use ($id, $token): void {
                    if (($this->inFlight[$id] ?? null) === $token) {
                        unset($this->inFlight[$id]);
                    }
                });
            } else {
                try {
                    ($this->flow)($ip);
                } catch (Throwable $exception) {
                    if ($id !== null) {
                        unset($this->inFlight[$id]);
                    }

                    throw $exception;
                }
            }
        }

        return $emitted;
    }
}
