<?php

declare(strict_types=1);

namespace Flow\Event;

use Flow\Internal\Signal;
use Flow\Ip;

/**
 * @template T
 */
final class PushEvent extends Signal
{
    /**
     * @param Ip<T> $ip
     */
    public function __construct(
        private readonly Ip $ip,
    ) {}

    /**
     * @return Ip<T>
     */
    public function getIp(): Ip
    {
        return $this->ip;
    }
}
