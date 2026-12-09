<?php

declare(strict_types=1);

namespace Hellcats\Original;

/** Matches the seeded 32-bit CPython MT19937 stream used to record the original fixtures. */
final class FixtureRandom
{
    private const SIZE = 624;
    private const PERIOD = 397;
    private const MASK = 0xffffffff;

    /** @var list<int> */
    private array $state = [19650218];
    private int $index = self::SIZE;

    public function __construct(int $seed)
    {
        for ($i = 1; $i < self::SIZE; ++$i) {
            $previous = $this->state[$i - 1];
            $this->state[$i] = (1812433253 * ($previous ^ ($previous >> 30)) + $i) & self::MASK;
        }

        // CPython initializes through init_by_array; these fixtures use single-word seeds.
        $i = 1;
        for ($remaining = self::SIZE; $remaining > 0; --$remaining) {
            $previous = $this->state[$i - 1];
            $this->state[$i] = (($this->state[$i] ^ (($previous ^ ($previous >> 30)) * 1664525)) + $seed) & self::MASK;
            $i = $this->nextSeedIndex($i);
        }
        for ($remaining = self::SIZE - 1; $remaining > 0; --$remaining) {
            $previous = $this->state[$i - 1];
            $this->state[$i] = (($this->state[$i] ^ (($previous ^ ($previous >> 30)) * 1566083941)) - $i) & self::MASK;
            $i = $this->nextSeedIndex($i);
        }
        $this->state[0] = 0x80000000;
    }

    private function nextSeedIndex(int $index): int
    {
        if ($index + 1 === self::SIZE) {
            $this->state[0] = $this->state[self::SIZE - 1];

            return 1;
        }

        return $index + 1;
    }

    private function word(): int
    {
        if ($this->index === self::SIZE) {
            for ($i = 0; $i < self::SIZE; ++$i) {
                $next = ($i + 1) % self::SIZE;
                $bits = ($this->state[$i] & 0x80000000) | ($this->state[$next] & 0x7fffffff);
                $this->state[$i] = $this->state[($i + self::PERIOD) % self::SIZE] ^ ($bits >> 1)
                    ^ (($bits & 1) === 0 ? 0 : 0x9908b0df);
            }
            $this->index = 0;
        }
        $word = $this->state[$this->index++];
        $word ^= $word >> 11;
        $word ^= ($word << 7) & 0x9d2c5680;
        $word ^= ($word << 15) & 0xefc60000;

        return $word ^ ($word >> 18);
    }

    public function fraction(): float
    {
        $high = $this->word() >> 5;
        $low = $this->word() >> 6;

        return ($high * 67108864 + $low) / 9007199254740992.0;
    }

    public function below(int $limit): int
    {
        $bits = strlen(decbin($limit));
        do {
            $value = $this->bits($bits);
        } while ($value >= $limit);

        return $value;
    }

    public function bits(int $count): int
    {
        if ($count < 1 || $count > 32) {
            throw new \InvalidArgumentException('Expected between 1 and 32 bits.');
        }

        return $this->word() >> (32 - $count);
    }
}
