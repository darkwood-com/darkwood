<?php

declare(strict_types=1);

namespace Flow\Internal;

use Closure;
use LogicException;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function is_string;

/** @internal Minimal routing for Flow's named methods when Symfony is absent. */
final class Dispatcher
{
    /** @var array<string,list<Closure>> */
    private array $listeners = [];

    public static function create(): EventDispatcherInterface|self
    {
        return class_exists(EventDispatcher::class) ? new EventDispatcher() : new self();
    }

    public function addSubscriber(Subscriber $subscriber): void
    {
        foreach ($subscriber::getSubscribedEvents() as $name => $method) {
            if (!is_string($method)) {
                throw new LogicException('Install symfony/event-dispatcher for advanced subscribers.');
            }
            $this->listeners[$name][] = $subscriber->{$method}(...);
        }
    }

    /**
     * @template E of Signal
     *
     * @param E $event
     *
     * @return E
     */
    public function dispatch(Signal $event, string $name): Signal
    {
        foreach ($this->listeners[$name] ?? [] as $listener) {
            if ($event->isPropagationStopped()) {
                break;
            }
            $listener($event);
        }

        return $event;
    }
}
