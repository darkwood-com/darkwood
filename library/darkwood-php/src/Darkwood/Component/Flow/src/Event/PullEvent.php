<?php

declare(strict_types=1);

namespace Flow\Event;

use Flow\Internal\Signal;
use Flow\Ip;

/**
 * @template T
 */
final class PullEvent extends Signal
{
    /**
     * @var list<Ip<T>>
     */
    private array $ips = [];

    /** @internal Upper bound passed down by a wrapping strategy. */
    public function __construct(public readonly int $limit = PHP_INT_MAX, public readonly ?object $owner = null) {}

    /**
     * @return Ip<T>[]
     */
    public function getIps(): array
    {
        return $this->ips;
    }

    /**
     * @param Ip<T> $ip
     */
    public function addIp(Ip $ip): void
    {
        $this->ips[] = $ip;
    }
}
