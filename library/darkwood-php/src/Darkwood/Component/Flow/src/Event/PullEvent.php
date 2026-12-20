<?php

declare(strict_types=1);

namespace Flow\Event;

use Flow\Internal\Signal;
use Flow\Ip;
use Flow\IpPool;

/**
 * @template T
 */
final class PullEvent extends Signal
{
    /**
     * @var IpPool<T>
     */
    private readonly IpPool $ipPool;

    public function __construct()
    {
        $this->ipPool = new IpPool();
    }

    /**
     * @return Ip<T>[]
     */
    public function getIps(): array
    {
        return $this->ipPool->getIps();
    }

    /**
     * @param Ip<T> $ip
     */
    public function addIp(Ip $ip): void
    {
        $this->ipPool->addIp($ip);
    }
}
