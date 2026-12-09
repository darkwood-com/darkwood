<?php

declare(strict_types=1);

namespace Fury\Port68k;

use Closure;
use DivisionByZeroError;
use RuntimeException;

final class Cpu68k
{
    private const WIDTH = [1 => 8, 2 => 16, 4 => 32];
    private const MASK = [1 => 0xff, 2 => 0xffff, 4 => 0xffffffff];
    private const M32 = 0xffffffff;
    private const INTERRUPT_RETURN = 0xffe000;

    public array $d = [0, 0, 0, 0, 0, 0, 0, 0];
    public array $a = [0, 0, 0, 0, 0, 0, 0, 0];
    public int $fx = 0;
    public int $fn = 0;
    public int $fz = 0;
    public int $fv = 0;
    public int $fc = 0;
    public bool $natives = true;
    public array $nativeHandlers = [];
    public ?Closure $onTrap = null;
    public ?Closure $onStub = null;
    public ?Closure $dispatch = null;
    public ?Closure $onSound = null;
    public ?Closure $onRoutine = null;
    public bool $inVbl = false;
    public array $blockSizes = [];
    public string $keymap;
    public ?array $trapLog = null;
    public array $timeTasks = [];
    public array $vblTasks = [];
    public array $colours;
    public int $stop = 0;
    public int $resume = 0;
    public int $ticks = 0;

    public function __construct(public string $mem)
    {
        $this->keymap = str_repeat("\0", 16);
        $this->colours = array_fill(0, 256, [0, 0, 0]);
    }

    public static function signed(int $value, int $size): int
    {
        $value &= self::MASK[$size];
        $bits = self::WIDTH[$size];

        return ($value & (1 << ($bits - 1))) !== 0 ? $value - (1 << $bits) : $value;
    }

    public function r8(int $address): int
    {
        return ord($this->mem[$address]);
    }

    public function r16(int $address): int
    {
        return (ord($this->mem[$address]) << 8) | ord($this->mem[$address + 1]);
    }

    public function r32(int $address): int
    {
        return (ord($this->mem[$address]) << 24) | (ord($this->mem[$address + 1]) << 16)
            | (ord($this->mem[$address + 2]) << 8) | ord($this->mem[$address + 3]);
    }

    public function w8(int $address, int $value): void
    {
        $this->mem[$address] = chr($value & 0xff);
    }

    public function w16(int $address, int $value): void
    {
        $this->mem[$address] = chr(($value >> 8) & 0xff);
        $this->mem[$address + 1] = chr($value & 0xff);
    }

    public function w32(int $address, int $value): void
    {
        $this->mem[$address] = chr(($value >> 24) & 0xff);
        $this->mem[$address + 1] = chr(($value >> 16) & 0xff);
        $this->mem[$address + 2] = chr(($value >> 8) & 0xff);
        $this->mem[$address + 3] = chr($value & 0xff);
    }

    public function fail(string $message): never
    {
        throw new RuntimeException($message);
    }

    public function trap(int $word): void
    {
        if ($this->onTrap === null) {
            $this->fail(sprintf('trap 0x%04x with no runtime', $word));
        }
        ($this->onTrap)($this, $word);
    }

    public function stub(int $address): void
    {
        if ($this->onStub === null) {
            $this->fail(sprintf('routine 0x%x is not generated', $address));
        }
        ($this->onStub)($this, $address);
    }

    public function native(string $name): bool
    {
        if (isset($this->nativeHandlers[$name])) {
            return ($this->nativeHandlers[$name])($this);
        }

        return match ($name) {
            'compiled_sprite' => $this->compiledSprite(),
            'present_view' => $this->presentView(),
            // The Original path uses generated routines for the remaining Native overrides.
            default => false,
        };
    }

    private function nz(int $result, int $size): void
    {
        $this->fn = ($result >> (self::WIDTH[$size] - 1)) & 1;
        $this->fz = (int) ($result === 0);
    }

    public function shift_lsl(int $size, int $value, int $count): int
    {
        return $this->shiftLeft($size, $value, $count, false);
    }

    public function shift_asl(int $size, int $value, int $count): int
    {
        return $this->shiftLeft($size, $value, $count, true);
    }

    private function shiftLeft(int $size, int $value, int $count, bool $arithmetic): int
    {
        $bits = self::WIDTH[$size];
        $this->fc = 0;
        $this->fv = 0;
        $result = $value;
        if ($count !== 0) {
            $this->fc = $count <= $bits ? ($value >> ($bits - $count)) & 1 : 0;
            $this->fx = $this->fc;
            $result = $count < $bits ? ($value << $count) & self::MASK[$size] : 0;
            if ($arithmetic) {
                if ($count >= $bits) {
                    $this->fv = (int) ($value !== 0);
                } else {
                    $top = $value >> ($bits - $count - 1);
                    $this->fv = (int) ($top !== 0 && $top !== (1 << ($count + 1)) - 1);
                }
            }
        }
        $this->nz($result, $size);

        return $result;
    }

    public function shift_lsr(int $size, int $value, int $count): int
    {
        $bits = self::WIDTH[$size];
        $this->fc = 0;
        $result = $value;
        if ($count !== 0) {
            $this->fc = $count <= $bits ? ($value >> ($count - 1)) & 1 : 0;
            $this->fx = $this->fc;
            $result = $count < $bits ? $value >> $count : 0;
        }
        $this->fv = 0;
        $this->nz($result, $size);

        return $result;
    }

    public function shift_asr(int $size, int $value, int $count): int
    {
        $this->fc = 0;
        $result = $value;
        if ($count !== 0) {
            $signed = self::signed($value, $size);
            $this->fc = ($signed >> min($count - 1, 63)) & 1;
            $this->fx = $this->fc;
            $result = ($signed >> min($count, 63)) & self::MASK[$size];
        }
        $this->fv = 0;
        $this->nz($result, $size);

        return $result;
    }

    public function shift_rol(int $size, int $value, int $count): int
    {
        return $this->rotate($size, $value, $count, true);
    }

    public function shift_ror(int $size, int $value, int $count): int
    {
        return $this->rotate($size, $value, $count, false);
    }

    private function rotate(int $size, int $value, int $count, bool $left): int
    {
        $bits = self::WIDTH[$size];
        $shift = $count % $bits;
        $result = $value;
        if ($shift !== 0) {
            $k = $left ? $shift : $bits - $shift;
            $result = (($value << $k) | ($value >> ($bits - $k))) & self::MASK[$size];
        }
        $this->fc = $count === 0 ? 0 : (($result >> ($left ? 0 : $bits - 1)) & 1);
        $this->fv = 0;
        $this->nz($result, $size);

        return $result;
    }

    public function shift_roxl(int $size, int $value, int $count): int
    {
        return $this->rotateExtend($size, $value, $count, true);
    }

    public function shift_roxr(int $size, int $value, int $count): int
    {
        return $this->rotateExtend($size, $value, $count, false);
    }

    private function rotateExtend(int $size, int $value, int $count, bool $left): int
    {
        $sign = self::WIDTH[$size] - 1;
        $extend = $this->fx;
        for ($i = 0; $i < $count; ++$i) {
            if ($left) {
                $carry = ($value >> $sign) & 1;
                $value = (($value << 1) | $extend) & self::MASK[$size];
            } else {
                $carry = $value & 1;
                $value = ($value >> 1) | ($extend << $sign);
            }
            $extend = $carry;
        }
        $this->fc = $this->fx = $extend;
        $this->fv = 0;
        $this->nz($value, $size);

        return $value;
    }

    public function div_w(int $signed, int $register, int $divisor): void
    {
        if ($divisor === 0) {
            throw new DivisionByZeroError('divide by zero trap');
        }
        $dividend = $this->d[$register];
        if ($signed) {
            $dividend = self::signed($dividend, 4);
            $divisor = self::signed($divisor, 2);
        }
        $quotient = intdiv($dividend, $divisor);
        $remainder = $dividend % $divisor;
        $this->fc = 0;
        $fits = $signed ? $quotient >= -0x8000 && $quotient <= 0x7fff : $quotient <= 0xffff;
        if (!$fits) {
            $this->fv = 1;

            return;
        }
        $this->d[$register] = (($remainder & 0xffff) << 16) | ($quotient & 0xffff);
        $this->fv = 0;
        $this->nz($quotient & 0xffff, 2);
    }

    public function divs_l(int $divisor, int $low, int $high, int $wide): void
    {
        $this->divideLong(true, $divisor, $low, $high, $wide !== 0);
    }

    public function divu_l(int $divisor, int $low, int $high, int $wide): void
    {
        $this->divideLong(false, $divisor, $low, $high, $wide !== 0);
    }

    private function divideLong(bool $signed, int $divisor, int $low, int $high, bool $wide): void
    {
        if ($divisor === 0) {
            throw new DivisionByZeroError('divide by zero trap');
        }
        $lower = $this->d[$low];
        $upper = $wide ? $this->d[$high] : 0;
        if ($signed) {
            $dividend = $wide ? ($upper << 32) | $lower : self::signed($lower, 4);
            $denominator = self::signed($divisor, 4);
            $possible = $dividend !== PHP_INT_MIN || $denominator !== -1;
            $quotient = $possible ? intdiv($dividend, $denominator) : 0;
            $remainder = $possible ? $dividend % $denominator : 0;
            $fits = $possible && $quotient >= -0x80000000 && $quotient <= 0x7fffffff;
        } else {
            // A high word at least as large as the divisor guarantees a quotient > 32 bits.
            $fits = $upper < $divisor;
            [$quotient, $remainder] = $fits ? self::divideUnsigned($upper, $lower, $divisor) : [0, 0];
        }
        $this->fc = 0;
        if (!$fits) {
            $this->fv = 1;

            return;
        }
        if ($wide || $high !== $low) {
            $this->d[$high] = $remainder & self::M32;
        }
        $this->d[$low] = $quotient & self::M32;
        $this->fv = 0;
        $this->nz($this->d[$low], 4);
    }

    /** Divide two unsigned words without overflowing PHP's signed integer. */
    private static function divideUnsigned(int $high, int $low, int $divisor): array
    {
        if ($high < 0x80000000) {
            $dividend = ($high << 32) | $low;

            return [intdiv($dividend, $divisor), $dividend % $divisor];
        }
        $quotient = 0;
        $remainder = $high;
        for ($bit = 31; $bit >= 0; --$bit) {
            $remainder = ($remainder << 1) | (($low >> $bit) & 1);
            if ($remainder >= $divisor) {
                $remainder -= $divisor;
                $quotient |= 1 << $bit;
            }
        }

        return [$quotient, $remainder];
    }

    public function muls_l(int $operand, int $low, int $high, int $wide): void
    {
        $this->multiplyLong(true, $operand, $low, $high, $wide !== 0);
    }

    public function mulu_l(int $operand, int $low, int $high, int $wide): void
    {
        $this->multiplyLong(false, $operand, $low, $high, $wide !== 0);
    }

    private function multiplyLong(bool $signed, int $operand, int $low, int $high, bool $wide): void
    {
        $input = $this->d[$low];
        if ($signed) {
            $product = self::signed($input, 4) * self::signed($operand, 4);
            $upper = ($product >> 32) & self::M32;
            $lower = $product & self::M32;
            $fits = self::signed($lower, 4) === $product;
        } else {
            // 16-bit limbs keep the intermediate products within signed PHP integers.
            $a = $input & 0xffff;
            $b = $input >> 16;
            $c = $operand & 0xffff;
            $d = $operand >> 16;
            $bottom = $a * $c;
            $middle = $b * $c + $a * $d + ($bottom >> 16);
            $lower = (($middle & 0xffff) << 16) | ($bottom & 0xffff);
            $upper = $b * $d + ($middle >> 16);
            $fits = $upper === 0;
        }
        $this->fc = 0;
        if ($wide) {
            $this->d[$high] = $upper;
            $this->d[$low] = $lower;
            $this->fv = 0;
            $this->fn = ($upper >> 31) & 1;
            $this->fz = (int) ($lower === 0 && $upper === 0);
        } else {
            $this->d[$low] = $lower;
            $this->fv = (int) !$fits;
            $this->nz($lower, 4);
        }
    }

    private function bitFieldResult(string $op, int $field, int $width, int $register): ?int
    {
        $mask = (1 << $width) - 1;
        $this->fn = ($field >> ($width - 1)) & 1;
        $this->fz = (int) ($field === 0);
        $this->fv = $this->fc = 0;
        switch ($op) {
            case 'bfextu':
                $this->d[$register] = $field;
                break;
            case 'bfexts':
                $value = $this->fn ? $field - (1 << $width) : $field;
                $this->d[$register] = $value & self::M32;
                break;
            case 'bfins':
                $value = $this->d[$register] & $mask;
                $this->fn = ($value >> ($width - 1)) & 1;
                $this->fz = (int) ($value === 0);

                return $value;
            case 'bfffo':
                $this->fail('bfffo not emulated');
        }

        return match ($op) {
            'bfclr' => 0,
            'bfset' => $mask,
            'bfchg' => $field ^ $mask,
            default => null,
        };
    }

    public function bf_mem(string $op, int $address, int $offset, int $size, int $register): void
    {
        $offset = self::signed($offset, 4);
        $width = ($size & 31) ?: 32;
        $address = ($address + ($offset >> 3)) & self::M32;
        $bit = $offset & 7;
        $bytes = intdiv($bit + $width + 7, 8);
        $span = 0;
        for ($i = 0; $i < $bytes; ++$i) {
            $span = ($span << 8) | $this->r8($address + $i);
        }
        $shift = 8 * $bytes - $bit - $width;
        $mask = (1 << $width) - 1;
        $field = ($span >> $shift) & $mask;
        $result = $this->bitFieldResult($op, $field, $width, $register);
        if ($result !== null) {
            $span = ($span & ~($mask << $shift)) | ($result << $shift);
            for ($i = 0; $i < $bytes; ++$i) {
                $this->w8($address + $i, $span >> (8 * ($bytes - 1 - $i)));
            }
        }
    }

    public function bf_reg(string $op, int $dataRegister, int $offset, int $size, int $register): void
    {
        $width = ($size & 31) ?: 32;
        $offset &= 31;
        $value = $this->d[$dataRegister];
        $rotated = $offset ? (($value << $offset) | ($value >> (32 - $offset))) & self::M32 : $value;
        $shift = 32 - $width;
        $result = $this->bitFieldResult($op, $rotated >> $shift, $width, $register);
        if ($result !== null) {
            $rotated = ($rotated & ((1 << $shift) - 1)) | ($result << $shift);
            $this->d[$dataRegister] = $offset
                ? (($rotated >> $offset) | ($rotated << (32 - $offset))) & self::M32
                : $rotated;
        }
    }

    public function cmp2(int $size, int $address, int $value, int $addressRegister, int $check): void
    {
        $read = match ($size) {
            1 => $this->r8(...),
            2 => $this->r16(...),
            4 => $this->r32(...),
        };
        $lower = self::signed($read($address), $size) & self::M32;
        $upper = self::signed($read($address + $size), $size) & self::M32;
        $value = self::signed($value, $addressRegister ? 4 : $size) & self::M32;
        $outside = $upper < $lower ? $value > $upper && $value < $lower : $value > $upper || $value < $lower;
        if ($outside && $check) {
            $this->fail('CHK2 out of range');
        }
        $this->fz = (int) ($value === $lower || $value === $upper);
        $this->fc = (int) $outside;
    }

    /** Execute the small instruction subset used by glyphs compiled into the emulated heap. */
    private function compiledSprite(): bool
    {
        $pc = $this->a[1];
        for ($step = 0; $step < 100000; ++$step) {
            $word = $this->r16($pc);
            if ($word === 0x4e75) {
                return true;
            }
            $register = ($word >> 9) & 7;
            if (($word & 0xf1ff) === 0xd0fc) {
                $this->a[$register] = ($this->a[$register] + self::signed($this->r16($pc + 2), 2)) & self::M32;
                $pc += 4;
                continue;
            }
            if (($word & 0xf1ff) === 0xd1fc) {
                $this->a[$register] = ($this->a[$register] + $this->r32($pc + 2)) & self::M32;
                $pc += 6;
                continue;
            }
            $mode = ($word >> 6) & 7;
            if (($word & 0xf038) === 0x5008 && in_array($mode & 3, [1, 2], true)) {
                $amount = $register ?: 8;
                $target = $word & 7;
                $this->a[$target] = ($this->a[$target] + (($word & 0x100) ? -$amount : $amount)) & self::M32;
                $pc += 2;
                continue;
            }
            $size = [0x1000 => 1, 0x3000 => 2, 0x2000 => 4][$word & 0xf000] ?? 0;
            if ($size === 0 || ($word & 0x3f) !== 0x3c || !in_array($mode, [2, 3, 5], true)) {
                $this->fail(sprintf('compiled code at 0x%x: 0x%04x not done by native_compiled_sprite', $pc, $word));
            }
            $value = $size === 4 ? $this->r32($pc + 2) : $this->r16($pc + 2) & self::MASK[$size];
            $pc += $size === 4 ? 6 : 4;
            $address = $this->a[$register];
            if ($mode === 5) {
                $address = ($address + self::signed($this->r16($pc), 2)) & self::M32;
                $pc += 2;
            }
            match ($size) {
                1 => $this->w8($address, $value),
                2 => $this->w16($address, $value),
                4 => $this->w32($address, $value),
            };
            if ($mode === 3) {
                $this->a[$register] = ($this->a[$register] + $size) & self::M32;
            }
            $this->nz($value, $size);
            $this->fv = $this->fc = 0;
        }
        $this->fail('compiled code ran 100,000 instructions without rts');
    }

    /** Use the fast path only if the emulated screen table doubles each byte unchanged. */
    private function presentView(): bool
    {
        static $doubling = null;
        if ($doubling === null) {
            $doubling = '';
            for ($word = 0; $word <= 0xffff; ++$word) {
                $high = chr($word >> 8);
                $low = chr($word & 0xff);
                $doubling .= $high.$high.$low.$low;
            }
        }
        $a5 = 0x400000;
        $table = $this->r32($this->r32($a5 - 6));
        if (substr($this->mem, $table, 0x40000) !== $doubling) {
            return false;
        }
        $width = $this->r16($a5 - 0x5452);
        $source = ($this->r32($a5 - 0x546e) + $this->d[0] + ($this->d[1] & 0xffff) * $width) & self::M32;
        $destination = $this->r32($a5 - 0x5d94);
        $rowBytes = $this->r32($a5 - 0x112);
        $sourceStep = 320 + self::signed($width - 320, 2);
        $destinationStep = 640 + self::signed(2 * $rowBytes - 640, 2);
        for ($row = 0; $row < 200; ++$row) {
            // Copy the row first, matching the original fast path when source and destination overlap.
            $bytes = substr($this->mem, $source, 320);
            for ($x = 0; $x < 320; ++$x) {
                $this->mem[$destination + 2 * $x] = $bytes[$x];
                $this->mem[$destination + 2 * $x + 1] = $bytes[$x];
            }
            $source += $sourceStep;
            $destination += $destinationStep;
        }
        $last = $this->r32($destination - $destinationStep + 636);
        $this->nz($last, 4);
        $this->fv = $this->fc = 0;

        return true;
    }

    public function idle(): void
    {
        $this->vbl(true);
    }

    public function vbl(bool $advance): void
    {
        $previous = $this->inVbl;
        $this->inVbl = true;
        try {
            $this->applyVbl($advance);
        } finally {
            $this->inVbl = $previous;
        }
    }

    private function applyVbl(bool $advance): void
    {
        if ($advance) {
            ++$this->ticks;
            $this->w32(0x16a, $this->ticks);
        }
        foreach ($this->vblTasks as $task) {
            $count = $this->r16($task + 10);
            if ($count === 0) {
                continue;
            }
            $this->w16($task + 10, $count - 1);
            if ($count === 1) {
                $registers = $this->saveRegisters();
                $log = $this->trapLog;
                $this->trapLog = null;
                $this->a[7] = ($this->a[7] - 0x44) & self::M32;
                $this->w32($this->a[7], self::INTERRUPT_RETURN);
                $this->a[0] = $task;
                try {
                    $this->dispatchTo($this->r32($task + 6));
                } finally {
                    $this->trapLog = $log;
                    $this->restoreRegisters($registers);
                }
            }
        }
        if ($this->onSound !== null) {
            $log = $this->trapLog;
            $this->trapLog = null;
            try {
                ($this->onSound)($this->interruptCall(...));
            } finally {
                $this->trapLog = $log;
            }
        }
    }

    public function interruptCall(int $address, array $arguments): void
    {
        $registers = $this->saveRegisters();
        $stack = ($this->a[7] - 0x40) & self::M32;
        foreach ($arguments as $value) {
            $stack = ($stack - 4) & self::M32;
            $this->w32($stack, $value);
        }
        $stack = ($stack - 4) & self::M32;
        $this->w32($stack, self::INTERRUPT_RETURN);
        $this->a[7] = $stack;
        try {
            $this->dispatchTo($address);
        } finally {
            $this->restoreRegisters($registers);
        }
    }

    private function dispatchTo(int $address): void
    {
        if ($this->dispatch === null) {
            $this->fail(sprintf('routine 0x%x with no dispatch table', $address));
        }
        ($this->dispatch)($this, $address);
    }

    private function saveRegisters(): array
    {
        return [$this->d, $this->a, $this->fx, $this->fn, $this->fz, $this->fv, $this->fc];
    }

    private function restoreRegisters(array $saved): void
    {
        [$this->d, $this->a, $this->fx, $this->fn, $this->fz, $this->fv, $this->fc] = $saved;
    }
}

function keymapOf(string $keys): string
{
    $codes = ['L' => 0x56, 'R' => 0x58, 'U' => 0x5b, 'D' => 0x54, 'S' => 0x31];
    $map = str_repeat("\0", 16);
    foreach (str_split($keys) as $key) {
        if (isset($codes[$key])) {
            $code = $codes[$key];
            $index = $code >> 3;
            $map[$index] = chr(ord($map[$index]) | (1 << ($code & 7)));
        }
    }

    return $map;
}

function macTrap(Cpu68k $cpu, int $word): void
{
    if ($cpu->trapLog !== null) {
        if ($cpu->trapLog === []) {
            $cpu->fail(sprintf('trap 0x%04x: the original made no more traps', $word));
        }
        [$expected, $ticks] = array_shift($cpu->trapLog);
        if ($expected !== $word) {
            $cpu->fail(sprintf('trap 0x%04x where the original called 0x%04x', $word, $expected));
        }
        $cpu->ticks = $ticks;
    }

    $stack = $cpu->a[7];
    $task = $cpu->a[0];
    switch ($word) {
        case 0xa975: // TickCount.
            $cpu->w32($stack, $cpu->ticks);
            break;
        case 0xa852: // HideCursor.
        case 0xa853: // ShowCursor.
        case 0xa937: // DrawMenuBar.
            break;
        case 0xa029: // HLock.
        case 0xa02a: // HUnlock.
        case 0xa064: // MoveHHi.
            $cpu->d[0] = 0;
            break;
        case 0xa800: // Sound Manager.
            $selector = $cpu->d[0];
            $sizes = [0x00200008 => 8, 0x00100008 => 10, 0x000c0008 => 0];
            if (!isset($sizes[$selector])) {
                $cpu->fail(sprintf('_SoundDispatch selector 0x%08x not emulated', $selector));
            }
            $cpu->a[7] = ($stack + $sizes[$selector]) & 0xffffffff;
            if ($selector === 0x000c0008) {
                $cpu->w32($cpu->a[7], 0);
            } else {
                $cpu->w16($cpu->a[7], 0);
            }
            break;
        case 0xa025: // GetHandleSize.
            $cpu->d[0] = ($cpu->blockSizes[$cpu->r32($task)] ?? 0) & 0xffffffff;
            break;
        case 0xa976: // GetKeys.
            $pointer = $cpu->r32($stack);
            $cpu->a[7] = ($stack + 4) & 0xffffffff;
            for ($i = 0; $i < 16; ++$i) {
                $cpu->mem[$pointer + $i] = $cpu->keymap[$i];
            }
            break;
        case 0xa974: // Button.
            $cpu->w16($stack, 0);
            break;
        case 0xa03b: // Delay.
            $cpu->ticks += $task;
            $cpu->d[0] = $cpu->ticks & 0xffffffff;
            break;
        case 0xa058: // InsTime.
            $cpu->timeTasks[$task] = null;
            $cpu->d[0] = 0;
            break;
        case 0xa05a: // PrimeTime.
            $cpu->timeTasks[$task] = [$cpu->ticks * 16_667, Cpu68k::signed($cpu->d[0], 4)];
            $cpu->d[0] = 0;
            break;
        case 0xa059: // RmvTime.
            $primed = $cpu->timeTasks[$task] ?? null;
            unset($cpu->timeTasks[$task]);
            $left = 0;
            if ($primed !== null) {
                [$start, $count] = $primed;
                $total = $count < 0 ? -$count : $count * 1000;
                $microseconds = $total - ($cpu->ticks * 16_667 - $start);
                if ($microseconds <= 0) {
                    $cpu->fail(sprintf('Time Manager task 0x%x ran out (tmAddr not emulated)', $task));
                }
                $left = $count < 0 ? -$microseconds : intdiv($microseconds, 1000);
            }
            $cpu->w32($task + 10, $left);
            $cpu->d[0] = 0;
            break;
        case 0xaa3f: // SetEntries.
            $table = $cpu->r32($stack);
            $count = $cpu->r16($stack + 4);
            $start = $cpu->r16($stack + 6);
            $cpu->a[7] = ($stack + 8) & 0xffffffff;
            for ($k = 0; $k <= $count; ++$k) {
                $entry = $table + 8 * $k;
                $index = ($start === 0xffff ? $cpu->r16($entry) : $start + $k) & 0xff;
                $cpu->colours[$index] = [$cpu->r16($entry + 2), $cpu->r16($entry + 4), $cpu->r16($entry + 6)];
            }
            break;
        default:
            $cpu->fail(sprintf('trap 0x%04x not in the port runtime', $word));
    }
}

/** One generated module with private routine names and an address-based dispatch table. */
abstract class GeneratedPort
{
    protected const ROUTINES = [];
    protected const JUMP_TABLE = [];
    public const TRACES_ROUTINES = false;

    public static function routineAddresses(): array
    {
        return array_keys(static::ROUTINES);
    }

    public static function hasRoutine(int $address): bool
    {
        return isset(static::ROUTINES[$address]);
    }

    public static function dispatch(Cpu68k $cpu, int $address): void
    {
        $address = static::JUMP_TABLE[$address] ?? $address;
        $routine = static::ROUTINES[$address] ?? null;
        if ($routine === null) {
            $cpu->fail(sprintf('no generated routine at 0x%x', $address));
        }
        static::$routine($cpu);
    }
}
