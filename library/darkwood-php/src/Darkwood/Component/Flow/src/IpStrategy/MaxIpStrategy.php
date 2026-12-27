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
     * @var WeakMap<object, true>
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

        $ips = $this->dispatcher->dispatch(new PullEvent(), Event::PULL)->getIps();
        foreach ($ips as $ip) {
            if ($this->processing < $this->max) {
                if (!isset($this->admitted[$ip])) {
                    $this->processing++;
                    $this->admitted[$ip] = true;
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
        // Free the slot on POP so it is freed even when another strategy wraps this one.
        // Only an IP admitted here frees a slot, and only once.
        $ip = $event->getIp();
        if (isset($this->admitted[$ip])) {
            unset($this->admitted[$ip]);
            $this->release();
        }
        $this->dispatcher->dispatch($event, Event::POP);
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
}
