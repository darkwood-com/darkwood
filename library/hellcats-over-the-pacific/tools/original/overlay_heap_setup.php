<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const OVERLAY_HEAP_BLOCK = 0x2c000;
const OVERLAY_OBJECTS = 0x24000;
const OVERLAY_CONTROLLERS = 0x25000;
const OVERLAY_OBJECT_LIST = 0x26000;
const OVERLAY_OBJECT_COUNT = 0x26100;
const OVERLAY_FIXTURE_FRAME = 1000;

/** Build a case with the overlay's real large-block allocator. */
final class OverlayHeapSetup
{
    private Unicorn68k $emulator;
    private string $before;

    public function __construct()
    {
        $this->emulator = initializedOverlay();
        $this->before = $this->emulator->snapshot();
        $this->apply([
            ...clearedFixtureBuffers([OVERLAY_HEAP_BLOCK => 0x2000, OVERLAY_OBJECTS => 0x800, OVERLAY_CONTROLLERS => 0x400, OVERLAY_OBJECT_LIST => 0x120]),
            [0x20c58, 4, 0], [0x20c5c, 4, OVERLAY_HEAP_BLOCK], [0x20c60, 4, 0x20c58],
            [OVERLAY_HEAP_BLOCK, 4, 0x400], [OVERLAY_HEAP_BLOCK + 4, 4, 0x20c58],
            [0x1b838, 4, OVERLAY_FIXTURE_FRAME], [0x1c1d0, 4, 0], [0x1c1d4, 4, 0], [0x1c1dc, 4, 0],
            [0x1d838, 4, 100000], [0x1d834, 4, 3000], [0x1d830, 4, -40000],
            [0x1d6fc, 4, 0x7fff0000], [0x1b88e, 2, 0], [0x1b88c, 2, 0],
        ]);
    }

    public function apply(array $writes): void
    {
        applyFixtureWrites($this->emulator, $writes);
    }

    public function write(int $address, int $size, int $value): void
    {
        $format = match ($size) { 1 => 'C', 2 => 'n', 4 => 'N' };
        $this->emulator->write($address, pack($format, $value));
    }

    public function read(int $address, int $size): int
    {
        return $this->emulator->readValue($address, $size);
    }

    public function call(int $routine, array $args, array $stubs = []): int
    {
        return $this->emulator->call($routine, $args, STACK_TOP, $stubs);
    }

    public function allocate(int $size): int
    {
        // Small allocations need the host sbrk stub. Use the large-block free list.
        return $this->call(0x1a48, [max($size, 32)]);
    }

    /** Allocate the two vertex buffers and a face table for one object record. */
    public function shape(int $index, int $vertices, int $faces, array $fields = []): int
    {
        $object = OVERLAY_OBJECTS + 0x80 * $index;
        $controller = OVERLAY_CONTROLLERS + 0x40 * $index;
        $this->apply([[$object, 1, 2], [$object + 8, 4, $controller], [$controller, 4, $object],
            [$object + 0x3a, 2, $faces], [$object + 0x36, 2, $vertices - $faces]]);

        $source = $this->allocate(12 * $vertices);
        $destination = $this->allocate(12 * $vertices);
        $writes = [];
        for ($word = 0; $word < 3 * $vertices; ++$word) {
            $writes[] = [$source + 4 * $word, 4, 0x1000 * $index + 17 * $word];
        }
        array_push($writes, [$object + 0x44, 4, $source], [$object + 0x4c, 4, $destination]);
        $this->apply($writes);

        $table = $this->allocate(0x20 * $faces);
        $this->apply([[$object + 0x48, 4, $table]]);
        for ($face = 0; $face < $faces; ++$face) {
            $this->apply([[$table + 0x20 * $face + 0x18, 4, $this->allocate(8)]]);
        }

        $offsets = ['range' => [0xc, 4], 'dist' => [0x10, 4], 'size' => [0x14, 4], 'x' => [0x18, 4],
            'y' => [0x1c, 4], 'z' => [0x20, 4], 'flags' => [4, 4], 'b1' => [1, 1], 'b2' => [2, 1],
            'b7' => [7, 1], 'shift' => [0x34, 2], 'seen' => [0x3c, 4], 'refs' => [3, 1]];
        $writes = [];
        foreach ($fields as $field => $value) {
            [$offset, $width] = $offsets[$field];
            $writes[] = [$object + $offset, $width, $value];
        }
        $this->apply($writes);

        return $object;
    }

    public function group(int $index, array $children): int
    {
        $object = OVERLAY_OBJECTS + 0x80 * $index;
        $controller = OVERLAY_CONTROLLERS + 0x40 * $index;
        $this->apply([[$object, 1, 3], [$object + 8, 4, $controller], [$controller, 4, $object]]);
        $table = $this->allocate(0x18 * count($children));
        foreach ($children as $index => $child) {
            $this->write($table + 0x18 * $index + 0x14, 4, $child);
        }
        $this->apply([[$object + 0x2e, 2, count($children)], [$object + 0x30, 4, $table]]);

        return $object;
    }

    public function writes(): array
    {
        return fixtureLongWrites($this->before, $this->emulator->snapshot(), STACK_GUARD);
    }
}
