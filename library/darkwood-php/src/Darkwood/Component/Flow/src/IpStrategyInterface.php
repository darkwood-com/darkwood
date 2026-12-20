<?php

declare(strict_types=1);

namespace Flow;

use Flow\Event\PoolEvent;
use Flow\Internal\Subscriber;

/**
 * @template T
 */
interface IpStrategyInterface extends Subscriber
{
    /**
     * @param PoolEvent<T> $event
     */
    public function pool(PoolEvent $event): void;
}
