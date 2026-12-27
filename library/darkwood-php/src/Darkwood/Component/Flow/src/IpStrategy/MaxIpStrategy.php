<?php

declare(strict_types=1);

namespace Flow\IpStrategy;

use Flow\Event;
use Flow\Event\PoolEvent;
use Flow\Event\PopEvent;
use Flow\Event\PullEvent;
use Flow\Event\PushEvent;
use Flow\Internal\Dispatcher;
use Flow\IpStrategyInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Throwable;
use WeakMap;

/**
 * @template T
 *
 * @implements IpStrategyInterface<T>
 */
class MaxIpStrategy implements IpStrategyInterface
{
    /**
     * @var IpStrategyInterface<T>
     */
    private readonly IpStrategyInterface $ipStrategy;

    private readonly Dispatcher|EventDispatcherInterface $dispatcher;

    private int $processing = 0;

    /**
     * IPs holding a slot, so a duplicate POP for the same IP cannot free a second slot.
     *
     * @var WeakMap<object, object|true>
     */
    private WeakMap $admitted;

    /**
     * @param null|IpStrategyInterface<T> $ipStrategy
     */
    public function __construct(
        private readonly int $max = 1,
        ?IpStrategyInterface $ipStrategy = null,
        ?EventDispatcherInterface $dispatcher = null,
    ) {
        $this->admitted = new WeakMap();
        $this->ipStrategy = $ipStrategy ?? new LinearIpStrategy();
        $this->dispatcher = $dispatcher ?? Dispatcher::create();
        $this->dispatcher->addSubscriber($this->ipStrategy);
    }

    public static function getSubscribedEvents(): array
    {
        return [
            Event::PUSH => 'push',
            Event::PULL => 'pull',
            Event::POP => 'pop',
            Event::POOL => 'pool',
        ];
    }

    /**
     * @param PushEvent<T> $event
     */
    public function push(PushEvent $event): void
    {
        $this->dispatcher->dispatch($event, Event::PUSH);
    }

    /**
     * @param PullEvent<T> $event
     */
    public function pull(PullEvent $event): void
    {
        // Do not shift from the inner pool while at capacity — re-PUSH would rotate FIFO order.
        if ($this->processing >= $this->max) {
            return;
        }

        $inner = new PullEvent(min($event->limit, $this->max - $this->processing), $event->owner);

        try {
            $this->dispatcher->dispatch($inner, Event::PULL);
        } catch (Throwable $exception) {
            // Transfer even an incomplete batch to the driver's rollback path.
            foreach ($inner->getIps() as $ip) {
                $event->addIp($ip);
            }

            throw $exception;
        }
        foreach ($inner->getIps() as $ip) {
            if ($this->processing < $this->max) {
                if (!isset($this->admitted[$ip])) {
                    $this->processing++;
                    $this->admitted[$ip] = $event->owner ?? true;
                }
                $event->addIp($ip);
            } else {
                $this->dispatcher->dispatch(new PushEvent($ip), Event::PUSH);
            }
        }
    }

    /**
     * @param PopEvent<T> $event
     */
    public function pop(PopEvent $event): void
    {
        $this->releaseIp($event);
        $this->dispatcher->dispatch($event, Event::POP);
    }

    /**
     * @internal roll back all built-in layers without replaying observers
     *
     * @param PopEvent<T> $event
     */
    public function abandon(PopEvent $event): void
    {
        $this->releaseIp($event);
        if ($this->ipStrategy instanceof self) {
            $this->ipStrategy->abandon($event);
        } elseif ($this->ipStrategy instanceof BurstIpStrategy) {
            $this->ipStrategy->completed($event);
        }
    }

    /**
     * @internal frees one slot; Flow calls it through the POP event, do not call it as well
     */
    public function release(): void
    {
        if (0 === $this->processing) {
            return;
        }

        $this->processing--;
    }

    public function pool(PoolEvent $event): void
    {
        $this->dispatcher->dispatch($event, Event::POOL);
    }

    /** @param PopEvent<T> $event */
    private function releaseIp(PopEvent $event): void
    {
        // Only an IP admitted here frees a slot, and only once.
        $ip = $event->getIp();
        $owner = $this->admitted[$ip] ?? null;
        if ($owner === true || ($owner !== null && $owner === $event->owner)) {
            unset($this->admitted[$ip]);
            $this->release();
        }
    }
}
