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
    /** @internal Built-in queues mark the transfer before subsequent observers run. */
    public bool $accepted = false;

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
