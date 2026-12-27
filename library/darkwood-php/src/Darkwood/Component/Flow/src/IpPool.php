<?php

declare(strict_types=1);

namespace Flow;

/**
 * @template T
 */
class IpPool
{
    /**
     * @var array<Ip<T>>
     */
    private array $ips = [];

    /**
     * Smallest key that may still hold an IP: keys only grow until the pool empties.
     */
    private int $head = 0;

    /**
     * @internal FIFO inputs never need a removal callback
     *
     * @param Ip<T> $ip
     */
    public function enqueue(Ip $ip): void
    {
        $this->ips[] = $ip;
    }

    /**
     * @param Ip<T> $ip
     *
     * @return callable A function that removes the added IP from the pool when called
     */
    public function addIp(Ip $ip): callable
    {
        $this->ips[] = $ip;
        $key = array_key_last($this->ips);

        return function () use ($ip, $key): void {
            // O(1) when the IP is still at its key; the key may have been reused after the pool emptied.
            if (($this->ips[$key] ?? null) !== $ip) {
                $key = array_search($ip, $this->ips, true);
                if ($key === false) {
                    return;
                }
            }
            unset($this->ips[$key]);
            if ($this->ips === []) {
                $this->reset();
            }
        };
    }

    /**
     * @return array<Ip<T>>
     */
    public function getIps(): array
    {
        return $this->ips;
    }

    /**
     * @return null|Ip<T>
     */
    public function shiftIp(): ?Ip
    {
        // array_shift() renumbers the whole array: O(n) per call, quadratic when draining a long queue.
        if ($this->ips === []) {
            return null;
        }
        while (!isset($this->ips[$this->head])) {
            $this->head++;
        }
        $ip = $this->ips[$this->head];
        unset($this->ips[$this->head]);
        $this->head++;
        if ($this->ips === []) {
            $this->reset();
        }

        return $ip;
    }

    /**
     * @return null|Ip<T>
     */
    public function popIp(): ?Ip
    {
        $ip = array_pop($this->ips);
        if ($this->ips === []) {
            $this->reset();
        }

        return $ip;
    }

    private function reset(): void
    {
        // A fresh array restarts keys at 0, so the head index cannot fall behind them.
        $this->ips = [];
        $this->head = 0;
    }
}
