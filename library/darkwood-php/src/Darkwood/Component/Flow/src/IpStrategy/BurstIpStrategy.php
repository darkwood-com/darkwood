<?php

declare(strict_types=1);

namespace Flow\IpStrategy;

use Flow\Event;
use Flow\Event\PopEvent;
use Flow\Event\PullEvent;
use Flow\Ip;
use InvalidArgumentException;
use WeakMap;

/**
 * FIFO admission. Use one instance per stage. Limit bounds active work, not the input queue.
 *
 * @template T
 *
 * @extends LinearIpStrategy<T>
 */
final class BurstIpStrategy extends LinearIpStrategy
{
    private int $active = 0;

    /** @var WeakMap<Ip<T>, object|true> IPs holding a slot; a repeated POP for one IP frees it once */
    private WeakMap $admitted;

    public function __construct(private readonly int $limit)
    {
        if ($limit < 1) {
            throw new InvalidArgumentException('Burst capacity must be positive.');
        }
        parent::__construct();
        $this->admitted = new WeakMap();
    }

    public static function getSubscribedEvents(): array
    {
        return parent::getSubscribedEvents() + [Event::POP => 'completed'];
    }

    /** @param PopEvent<T> $event */
    public function completed(PopEvent $event): void
    {
        $ip = $event->getIp();
        $owner = $this->admitted[$ip] ?? null;
        if ($owner === true || ($owner !== null && $owner === $event->owner)) {
            unset($this->admitted[$ip]);
            $this->active--;
        }
    }

    public function pull(PullEvent $event): void
    {
        $remaining = $event->limit;
        while ($this->active < $this->limit && $remaining-- > 0) {
            $ip = $this->ipPool->shiftIp();
            if (!$ip instanceof Ip) {
                break;
            }
            // An IP re-queued by an outer strategy after this one counted it is not counted twice.
            if (!isset($this->admitted[$ip])) {
                $this->active++;
                $this->admitted[$ip] = $event->owner ?? true;
            }
            $event->addIp($ip);
        }
    }
}
