<?php

declare(strict_types=1);

namespace Flow\Driver;

use Closure;
use Flow\Event;
use Flow\Event\AsyncEvent;
use Flow\Event\PoolEvent;
use Flow\Event\PullEvent;
use Flow\Internal\Dispatcher;
use Flow\Ip;
use Flow\JobInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Throwable;

trait DriverTrait
{
    /**
     * @param array<Dispatcher|EventDispatcherInterface> $dispatchers
     */
    public function countIps(array $dispatchers): int
    {
        $count = 0;
        foreach ($dispatchers as $dispatcher) {
            $count += $dispatcher->dispatch(new PoolEvent(), Event::POOL)->size();
        }

        return $count;
    }

    /**
     * @param array<mixed>     $stream
     * @param array<Ip<mixed>> $pending earlier pulls collected before starting a stream batch
     *
     * @return array<Ip<mixed>>
     */
    private function pullIps(array &$stream, int $index, array &$pending = []): array
    {
        if (isset($stream['hasFailure']) && ($stream['hasFailure'])()) {
            return [];
        }
        $event = new PullEvent(owner: $stream['owner'] ?? null);

        try {
            return $stream['dispatchers'][$index]->dispatch($event, Event::PULL)->getIps();
        } catch (Throwable $exception) {
            if (!isset($stream['reportFailure'])) {
                throw $exception;
            }
            ($stream['reportFailure'])($exception);
            foreach ([...$pending, ...$event->getIps()] as $ip) {
                ($stream['abandon'])($index, $ip);
            }
            $pending = [];

            return [];
        }
    }

    /** @param array<mixed> $stream */
    private function hasWork(array $stream, int $ticks): bool
    {
        if (!($stream['hasFailure'])()) {
            return $this->countIps($stream['dispatchers']) > 0 || $ticks > 0;
        }

        // Drain work already accepted by handlers, ignoring queues and recurring timers.
        foreach ($stream['handlers'] as $handler) {
            $pool = new PoolEvent();
            $handler->pool($pool);
            if ($pool->size() > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<mixed>                      $stream
     * @param Closure|JobInterface<mixed,mixed> $job
     * @param Ip<mixed>                         $ip
     *
     * @return AsyncEvent<mixed>
     */
    private function createAsyncEvent(
        array &$stream,
        Closure $async,
        Closure $defer,
        Closure|JobInterface $job,
        Ip $ip,
        int $index,
    ): AsyncEvent {
        $event = new AsyncEvent(
            $async,
            $defer,
            $job,
            $ip,
            static function (mixed $data) use (&$stream, $index, $ip): void {
                ($stream['complete'])($index, $ip, $data);
            },
        );
        $event->onFailure(static function (Throwable $exception, bool $settled) use (&$stream, $index, $ip): void {
            if ($settled) {
                ($stream['reportFailure'])($exception);

                return;
            }

            ($stream['failIp'])($index, $ip, $exception);
        });

        return $event;
    }

    /**
     * @param AsyncEvent<mixed> $event
     */
    private function dispatchAsyncEvent(Dispatcher|EventDispatcherInterface $dispatcher, AsyncEvent $event): void
    {
        try {
            $dispatcher->dispatch($event, Event::ASYNC);
        } catch (Throwable $exception) {
            $event->interrupted($exception);

            return;
        }
        if ($event->isPropagationStopped()) {
            $event->interrupted();
        }
    }
}
