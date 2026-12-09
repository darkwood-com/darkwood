<?php

declare(strict_types=1);

namespace Fury\Emu;

use RuntimeException;

/** Common memory layout and heap for the original emulator and generated port. */
abstract class MacMemory
{
    public const A0 = 1;
    public const A1 = 2;
    public const A5 = 6;
    public const A6 = 7;
    public const A7 = 8;
    public const D0 = 9;
    public const D1 = 10;
    public const SR = 17;
    public const PC = 18;

    public const MEMORY = 0x1000000;
    private const SEGMENT_BASE = 0x100000;
    private const SEGMENT_STRIDE = 0x10000;
    public const WORLD = 0x400000;
    private const HEAP_END = 0xd00000;
    public const STACK = 0xf00000;
    public const STOP = 0xfff000;

    private int $heap = 0x480000;
    private int $masters = self::HEAP_END;
    private array $sizes = [];
    private array $free = [];
    private array $capacity = [];

    abstract public function read(int $address, int $length): string;

    abstract public function write(int $address, string $data): void;

    abstract public function register(int $id): int;

    abstract public function setRegister(int $id, int $value): void;

    abstract public function stop(): void;

    public static function segment(int $id): int
    {
        return self::SEGMENT_BASE + $id * self::SEGMENT_STRIDE;
    }

    protected function loadSegments(string $extracted): void
    {
        foreach (glob("$extracted/CODE/*.bin") as $path) {
            $id = (int) pathinfo($path, PATHINFO_FILENAME);
            if ($id > 0) {
                $this->write(self::segment($id), resourceBytes($path));
            }
        }
    }

    protected function loadWorld(string $extracted): void
    {
        $code = resourceBytes("$extracted/CODE/0.bin");
        $below = unpack('N', $code, 4)[1];
        $data = resourceBytes("$extracted/DATA/0.bin");
        $zero = resourceBytes("$extracted/ZERO/0.bin");
        $world = '';
        $zeros = 0;
        foreach (str_split($data, 2) as $word) {
            $world .= $word;
            if ($word === "\0\0") {
                $world .= str_repeat("\0", unpack('n', $zero, $zeros)[1]);
                $zeros += 2;
            }
        }
        if (strlen($world) !== $below) {
            throw new RuntimeException(sprintf('DATA 0 + ZERO 0 expand to %d bytes, CODE 0 says %d', strlen($world), $below));
        }
        $this->write(self::WORLD - $below, $world);
        $relocations = resourceBytes("$extracted/DREL/0.bin");
        foreach (unpack('n*', $relocations) as $offset) {
            $address = $this->a5($offset >= 0x8000 ? $offset - 0x10000 : $offset);
            $this->writeLong($address, $this->readLong($address) + self::WORLD);
        }
    }

    public function a5(int $offset): int
    {
        return self::WORLD + $offset;
    }

    public function readByte(int $address): int
    {
        return ord($this->read($address, 1));
    }

    public function readWord(int $address): int
    {
        return unpack('n', $this->read($address, 2))[1];
    }

    public function writeByte(int $address, int $value): void
    {
        $this->write($address, chr($value & 0xff));
    }

    public function writeWord(int $address, int $value): void
    {
        $this->write($address, pack('n', $value));
    }

    public function readLong(int $address): int
    {
        return unpack('N', $this->read($address, 4))[1];
    }

    public function writeLong(int $address, int $value): void
    {
        $this->write($address, pack('N', $value));
    }

    public function newPointer(int $size): int
    {
        if ($size < 0) {
            throw new RuntimeException('Cannot allocate a negative block size.');
        }
        foreach ($this->free as $index => [$pointer, $capacity]) {
            if ($capacity >= $size) {
                array_splice($this->free, $index, 1);

                return $this->initializePointer($pointer, $size, $capacity);
            }
        }
        $pointer = ($this->heap + 15) & ~15;
        if ($size > self::HEAP_END - $pointer) {
            throw new RuntimeException('Emulated heap exhausted.');
        }
        $this->heap = $pointer + $size;

        return $this->initializePointer($pointer, $size, $size);
    }

    private function initializePointer(int $pointer, int $size, int $capacity): int
    {
        $this->write($pointer, str_repeat("\0", $size));
        $this->sizes[$pointer] = $size;
        $this->capacity[$pointer] = $capacity;

        return $pointer;
    }

    public function pointerSize(int $pointer): int
    {
        return $this->sizes[$pointer] ?? 0;
    }

    public function &blockSizes(): array
    {
        return $this->sizes;
    }

    public function copyHeapFrom(self $original): void
    {
        $this->heap = $original->heap;
        $this->masters = $original->masters;
        $this->sizes = $original->sizes;
        $this->free = $original->free;
        $this->capacity = $original->capacity;
    }

    public function disposePointer(int $pointer): void
    {
        if (isset($this->sizes[$pointer])) {
            $this->free[] = [$pointer, $this->capacity[$pointer]];
            unset($this->sizes[$pointer], $this->capacity[$pointer]);
        }
    }

    public function disposeHandle(int $handle): void
    {
        if ($handle !== 0) {
            $this->disposePointer($this->readLong($handle));
        }
    }

    public function newHandle(int $size): int
    {
        $handle = $this->masters;
        $this->masters += 4;
        $this->writeLong($handle, $this->newPointer($size));

        return $handle;
    }

    public function setHandleSize(int $handle, int $size): void
    {
        $old = $this->readLong($handle);
        $bytes = $this->read($old, min($size, $this->pointerSize($old)));
        $pointer = $this->newPointer($size);
        $this->write($pointer, $bytes);
        $this->writeLong($handle, $pointer);
    }

    /** Install original CODE 0 offsets as resident absolute jumps above A5. */
    public function loadJumpTable(string $extracted): void
    {
        $code = resourceBytes("$extracted/CODE/0.bin");
        ['length' => $length, 'offset' => $offset] = unpack('Nlength/Noffset', $code, 8);
        if ($length % 8 !== 0 || $length > strlen($code) - 16) {
            throw new RuntimeException('Invalid CODE 0 jump table.');
        }
        $table = '';
        for ($entry = 16; $entry < 16 + $length; $entry += 8) {
            ['offset' => $routine, 'segment' => $segment] = unpack('noffset/x2/nsegment', $code, $entry);
            $table .= pack('nnN', $routine, 0x4ef9, self::segment($segment) + $routine + 4);
        }
        $this->write($this->a5($offset), $table);
    }

    /** Pop left-to-right Pascal arguments and leave the result slot on top. */
    public function pascalArguments(array $widths): array
    {
        $stack = $this->register(self::A7);
        $arguments = [];
        foreach (array_reverse($widths) as $width) {
            $arguments[] = unpack(self::format($width), $this->read($stack, $width))[1];
            $stack += $width;
        }
        $this->setRegister(self::A7, $stack);

        return array_reverse($arguments);
    }

    protected static function format(int $width): string
    {
        return match ($width) {1 => 'C', 2 => 'n', 4 => 'N'};
    }
}
