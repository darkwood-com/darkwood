<?php

declare(strict_types=1);

namespace Fury\Emu;

require_once __DIR__.'/mac68k.php';

/** Double-buffered Sound Manager channels driven by the emulated VBL clock. */
final class SoundManager
{
    private const CHANNEL_SIZE = 0x424;
    private const RATE_PER_TICK = 60 << 16;
    private const READY = 1;
    private const LAST = 4;

    private array $playing = [];
    /** @var array<int, string> Unsigned 8-bit samples emitted by each channel. */
    public array $out = [];
    public array $rates = [];
    public bool $keepOutput = true;

    public function __construct(private readonly MacMemory $mac)
    {
    }

    public function copyPlaybackFrom(self $original): void
    {
        $this->playing = array_map(static fn (object $channel): object => clone $channel, $original->playing);
        $this->rates = $original->rates;
        $this->out = [];
    }

    public function newChannel(int $variable): void
    {
        if ($this->mac->readLong($variable) === 0) {
            $this->mac->writeLong($variable, $this->mac->newPointer(self::CHANNEL_SIZE));
        }
    }

    public function playDoubleBuffer(int $channel, int $header): void
    {
        $rate = $this->mac->readLong($header + 8);
        $this->playing[$channel] = (object) [
            'rate' => $rate,
            'buffers' => [$this->mac->readLong($header + 12), $this->mac->readLong($header + 16)],
            'callback' => $this->mac->readLong($header + 20),
            'current' => 0,
            'position' => 0,
            'fraction' => 0,
        ];
        $this->out[$channel] ??= '';
        $this->rates[$channel] = $rate;
    }

    public function stop(int $channel): void
    {
        unset($this->playing[$channel]);
    }

    public function status(int $channel, int $length, int $record): void
    {
        $this->mac->write($record, str_repeat("\0", $length));
        if ($length > 12 && isset($this->playing[$channel])) {
            $this->mac->writeByte($record + 12, 1);
        }
    }

    public function tick(callable $interruptCall): void
    {
        foreach (array_keys($this->playing) as $channel) {
            $state = $this->playing[$channel] ?? null;
            if ($state === null) {
                continue;
            }
            $total = $state->fraction + $state->rate;
            $remaining = intdiv($total, self::RATE_PER_TICK);
            $state->fraction = $total % self::RATE_PER_TICK;
            while ($remaining > 0 && isset($this->playing[$channel])) {
                $buffer = $state->buffers[$state->current];
                $frames = $this->mac->readLong($buffer);
                $take = min($remaining, max(0, $frames - $state->position));
                if ($take > 0 && $this->keepOutput) {
                    $this->out[$channel] .= $this->mac->read($buffer + 16 + $state->position, $take);
                }
                $state->position += $take;
                $remaining -= $take;
                if ($state->position < $frames) {
                    break;
                }
                $flags = $this->mac->readLong($buffer + 4);
                if (($flags & self::LAST) !== 0) {
                    $this->stop($channel);
                    break;
                }
                $this->mac->writeLong($buffer + 4, $flags & ~self::READY);
                $state->current ^= 1;
                $state->position = 0;
                $interruptCall($state->callback, [$channel, $buffer]);
                if (($this->mac->readLong($state->buffers[$state->current] + 4) & self::READY) === 0) {
                    $this->stop($channel);
                }
            }
        }
    }
}
