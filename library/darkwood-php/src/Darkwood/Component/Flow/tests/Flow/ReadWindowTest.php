<?php

declare(strict_types=1);

namespace Flow\Test\Flow;

use Closure;
use DomainException;
use Flow\Driver\FiberDriver;
use Flow\Event;
use Flow\Flow\Flow;
use Flow\Flow\TransportFlow;
use Flow\Ip;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;

final class ReadWindowTest extends TestCase
{
    #[DataProvider('provideStopAndResumeCases')]
    public function testStopAndResume(bool $lazy, int $size): void
    {
        $driver = new class extends FiberDriver {
            public Closure $read;

            public function tick(float $interval, Closure $callback): Closure
            {
                $this->read = $callback;

                return static function (): void {};
            }
        };
        $source = new class($lazy) implements ReceiverInterface {
            public int $received = 0;
            public int $acked = 0;
            public int $reads = 0;
            public Closure $stop;

            public function __construct(private readonly bool $lazy) {}

            public function get(int $fetchSize = 1): iterable
            {
                if (++$this->reads > 1) {
                    return [];
                }
                $items = $this->items($fetchSize);

                return $this->lazy ? $items : iterator_to_array($items);
            }

            /** @return iterable<Envelope> */
            private function items(int $size): iterable
            {
                for ($i = 0; $i <= $size; $i++) {
                    if (++$this->received === 1) {
                        ($this->stop)();
                    }
                    yield new Envelope(new stdClass());
                }
            }

            public function ack(Envelope $envelope): void
            {
                $this->acked++;
            }

            public function reject(Envelope $envelope): void
            {
                throw new LogicException();
            }
        };
        $target = new InMemoryTransport();
        $transport = new TransportFlow(new Flow(static fn (Envelope $item): Envelope => $item, null, null, null, null, $driver), $source, $target, $driver);
        $source->stop = $transport->pull(1, $size);
        ($driver->read)();
        $transport->await();
        self::assertSame(0, $source->acked);
        self::assertCount(0, $target->getSent());
        foreach ([$size, $size + 1] as $expected) {
            $stop = $transport->pull(1, $size);
            ($driver->read)();
            $stop();
            $transport->await();
            self::assertSame($lazy ? $expected : $size + 1, $source->received);
            self::assertSame($expected, $source->acked);
            self::assertCount($expected, $target->getSent());
        }
    }

    /** @return iterable<array{bool,int}> */
    public static function provideStopAndResumeCases(): iterable
    {
        foreach ([1, 2, 3, 4, 8, 16, 32] as $size) {
            yield [false, $size];
            yield [true, $size];
        }
    }

    public function testLatePushFailureKeepsTheReceiptUntilCompletion(): void
    {
        $dispatcher = new EventDispatcher();
        $flow = new Flow(static fn (int $value): int => $value, dispatcher: $dispatcher);
        $dispatcher->addListener(Event::PUSH, static function (): never {
            throw new DomainException('after enqueue');
        }, -100);
        $finished = 0;

        try {
            $flow->submitTracked(new Ip(7), static function () use (&$finished): void {
                $finished++;
            });
            self::fail('Expected observer failure');
        } catch (DomainException $error) {
            self::assertSame('after enqueue', $error->getMessage());
        }
        self::assertSame(0, $finished);
        $flow->await();
        self::assertSame(1, $finished);
    }
}
