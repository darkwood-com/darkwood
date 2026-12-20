<?php

declare(strict_types=1);

namespace Flow\Event;

use Flow\Ip;
use Symfony\Contracts\EventDispatcher\Event;

use function count;

/**
 * @template T
 */
final class PoolEvent extends Event
{
    /** @var list<array<Ip<T>>> */
    private array $chunks = [];
    private int $size = 0;

    public function size(): int
    {
        return $this->size;
    }

    /**
     * @param array<Ip<T>> $ips
     */
    public function addIps(array $ips): void
    {
        if ($ips !== []) {
            $this->chunks[] = $ips;
            $this->size += count($ips);
        }
    }

    /**
     * @return array<Ip<T>>
     */
    public function getIps(): array
    {
        $result = [];
        foreach ($this->chunks as $chunk) {
            foreach ($chunk as $ip) {
                $result[] = $ip;
            }
        }

        return $result;
    }
}
