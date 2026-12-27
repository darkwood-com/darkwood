<?php

declare(strict_types=1);

namespace Flow\Event;

use Flow\Internal\Signal;
use Flow\Ip;

/**
 * @template T
 */
final class PopEvent extends Signal
{
    /**
     * @param Ip<T> $ip
     */
    public function __construct(
        private readonly Ip $ip,
        /** @internal Only the driver that reserved the slot may return it. */
        public readonly ?object $owner = null,
    ) {}

    /**
     * @return Ip<T>
     */
    public function getIp(): Ip
    {
        return $this->ip;
    }
}
