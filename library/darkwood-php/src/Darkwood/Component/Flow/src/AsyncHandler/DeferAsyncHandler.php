<?php

declare(strict_types=1);

namespace Flow\AsyncHandler;

use Flow\AsyncHandlerInterface;
use Flow\Event;
use Flow\Event\AsyncEvent;
use Flow\Event\PoolEvent;
use Flow\Exception\LogicException;
use Flow\Exception\RuntimeException;
use Flow\IpPool;

/**
 * @template T
 *
 * @implements AsyncHandlerInterface<T>
 */
final readonly class DeferAsyncHandler implements AsyncHandlerInterface
{
    /**
     * @var IpPool<T>
     */
    private IpPool $ipPool;

    public function __construct()
    {
        $this->ipPool = new IpPool();
    }

    public static function getSubscribedEvents(): array
    {
        return [
            Event::ASYNC => 'async',
            Event::POOL => 'pool',
        ];
    }

    public function async(AsyncEvent $event): void
    {
        $ip = $event->getIp();
        $job = $event->getJob();

        $complete = static function ($result) use ($event): void {
            if (!$event->settle()) {
                $event->fail(new LogicException('A deferred continuation completed more than once.'));

                return;
            }

            // A failing deferred callback gives an error value: pass it on like any job error (EXP-076).
            $event->getCallback()($result instanceof RuntimeException ? $result : $result[0]);
        };

        $event->execute(static function () use ($job, $ip, $event, $complete): void {
            $next = $job([$ip->data, $event->getDefer()]);
            $next($complete);
        }, $this->ipPool->addIp($ip));
    }

    public function pool(PoolEvent $event): void
    {
        $event->addIps($this->ipPool->getIps());
    }
}
