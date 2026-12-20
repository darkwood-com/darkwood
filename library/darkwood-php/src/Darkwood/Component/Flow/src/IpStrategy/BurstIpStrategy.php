<?php

declare(strict_types=1);

namespace Flow\IpStrategy;

use Flow\Event;
use Flow\Ip;
use Flow\Event\PopEvent;
use Flow\Event\PullEvent;
use InvalidArgumentException;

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

    public function __construct(private readonly int $limit)
    {
        if ($limit < 1) {
            throw new InvalidArgumentException('Burst capacity must be positive.');
        }
        parent::__construct();
    }

    public static function getSubscribedEvents(): array
    {
        return parent::getSubscribedEvents() + [Event::POP => 'completed'];
    }

    /** @param PopEvent<T> $event */
    public function completed(PopEvent $event): void
    {
        $this->active--;
    }

    public function pull(PullEvent $event): void
    {
        while ($this->active < $this->limit) {
            $ip = $this->ipPool->shiftIp();
            if (!$ip instanceof Ip) {
                break;
            }
            $this->active++;
            $event->addIp($ip);
        }
    }
}
