<?php

declare(strict_types=1);

namespace Fury\Emu;

use RuntimeException;
use function Fury\Tools\makeDirectory;

require_once __DIR__.'/mac68k.php';
require_once __DIR__.'/../cli.php';

const Q_TYPES = ['QMAP', 'QBRT', 'QB16', 'QBRX', 'QFLM', 'QMOD'];

/** Fields read at CODE 2:0x3f02..0x3f50. The header starts at bit zero. */
function compressedHeader(string $packed): array
{
    $header = [];
    $offset = 0;
    foreach (['unpacked_size' => 20, 'field_3bit_a' => 3, 'field_9bit' => 9, 'field_12bit' => 12, 'field_3bit_b' => 3] as $name => $width) {
        $value = 0;
        for ($last = $offset + $width; $offset < $last; ++$offset) {
            $byte = ord($packed[intdiv($offset, 8)] ?? "\0");
            $value = ($value << 1) | (($byte >> (7 - $offset % 8)) & 1);
        }
        $header[$name] = $value;
    }

    return $header;
}

final class QUnpacker
{
    private const SOURCE_SLOT = -0x6ed2;
    private const DESTINATION_SLOT = -0x6ed6;
    private const HANDLE_SLOT = -0x6eda;
    private const DECODER_SLOT = -0x6ece;
    private const DECODER_SIZE = 30000;
    private const SOURCE_CAPACITY = 0x80000;
    private const DESTINATION_CAPACITY = 0x200000;

    private Mac68k $mac;
    private int $source;
    private int $destination;

    public function __construct(string $extracted)
    {
        // The emulated trap sites are CODE 2 offsets from the Mac 1.1 layout.
        requireRoutineWord("$extracted/CODE/2.bin", 0x426a, 0xa0bd, 'The decompressor');
        $this->mac = $mac = new Mac68k($extracted);
        $decoder = $mac->newPointer(self::DECODER_SIZE);
        $mac->writeLong($mac->a5(self::DECODER_SLOT), $decoder);
        $this->source = $mac->newPointer(self::SOURCE_CAPACITY);
        $this->destination = $mac->newPointer(self::DESTINATION_CAPACITY);

        $nothing = static fn (Mac68k $mac) => $mac->setRegister(Mac68k::D0, 0);
        $debugger = static function (): never {
            throw new RuntimeException('_Debugger reached');
        };
        $mac->trapSites(2, [
            0x3ed2 => static fn (Mac68k $mac) => $mac->setRegister(Mac68k::D0, 0x400000), // CompactMem
            0x3eea => $nothing, 0x3ef0 => $nothing, 0x3f9c => $nothing,
            0x3fb2 => static function (Mac68k $mac): void {
                $mac->setRegister(Mac68k::A0, $mac->newHandle($mac->register(Mac68k::D0)));
                $mac->setRegister(Mac68k::D0, 0);
            },
            0x3fbc => $debugger, 0x3fc2 => $nothing, 0x3fe4 => $debugger,
            0x426a => static function (Mac68k $mac) use ($decoder): void {
                $mac->invalidateCode($decoder, self::DECODER_SIZE);
                $mac->setRegister(Mac68k::D0, 0);
            },
            0x4406 => $nothing, 0x4412 => $nothing,
        ]);
    }

    public function unpack(string $packed): string
    {
        $size = compressedHeader($packed)['unpacked_size'];
        if (strlen($packed) + 16 > self::SOURCE_CAPACITY || $size + 16 > self::DESTINATION_CAPACITY) {
            throw new RuntimeException('Compressed resource exceeds the emulated buffers.');
        }
        $mac = $this->mac;
        $mac->write($this->source, $packed.str_repeat("\0", 16));
        $mac->write($this->destination, str_repeat("\0", $size + 16));
        $mac->writeLong($mac->a5(self::SOURCE_SLOT), $this->source);
        $mac->writeLong($mac->a5(self::DESTINATION_SLOT), $this->destination);
        $mac->writeLong($mac->a5(self::HANDLE_SLOT), 0);
        try {
            $mac->call(2, 0x3ec4, [[0, 4]]);

            return $mac->read($this->destination, $size);
        } finally {
            // CODE 2:0x3e8c clears the caller's source and destination selectors.
            foreach ([self::SOURCE_SLOT, self::DESTINATION_SLOT, self::HANDLE_SLOT] as $slot) {
                $mac->writeLong($mac->a5($slot), 0);
            }
        }
    }
}

function unpackResources(array $arguments): int
{
    if (count($arguments) < 3 || in_array($arguments[1], ['-h', '--help'], true)) {
        echo "Usage: php tools/emu/q_unpack.php EDITION --all\n"
            ."       php tools/emu/q_unpack.php EDITION TYPE [ID ...]\n";

        return in_array($arguments[1] ?? '', ['-h', '--help'], true) ? 0 : 2;
    }
    [, $edition, $type] = $arguments;
    $directory = "sources/extracted/$edition";
    $extracted = dirname(__DIR__, 2)."/$directory";
    $records = json_decode(resourceBytes("$extracted/datafork_resources.json"), true, flags: JSON_THROW_ON_ERROR);
    $ids = array_map('intval', array_slice($arguments, 3));
    $selected = array_filter($records, static fn (array $resource): bool => $type === '--all'
        ? in_array($resource['type'], Q_TYPES, true)
        : $resource['type'] === $type && ($ids === [] || in_array($resource['id'], $ids, true)));
    $output = "$extracted/unpacked";
    $indexPath = "$output/index.json";
    $index = is_file($indexPath) ? json_decode(resourceBytes($indexPath), true, flags: JSON_THROW_ON_ERROR) : [];

    $emulator = new QUnpacker($extracted);
    $failures = 0;
    foreach ($selected as $resource) {
        $packed = resourceBytes("$extracted/{$resource['payload']}");
        $key = "{$resource['type']}/{$resource['id']}";
        try {
            $data = $emulator->unpack($packed);
        } catch (RuntimeException $error) {
            ++$failures;
            $index[$key] = ['error' => $error->getMessage()];
            echo "$key: FAILED {$error->getMessage()}\n";
            continue;
        }
        $destination = $output.'/'.str_replace(' ', '_', $resource['type']);
        makeDirectory($destination);
        putEmulatedResource("$destination/{$resource['id']}.bin", $data);
        $index[$key] = [
            'packed_size' => strlen($packed), 'packed_sha256' => hash('sha256', $packed),
            'unpacked_size' => strlen($data), 'unpacked_sha256' => hash('sha256', $data), 'header' => compressedHeader($packed),
        ];
    }
    ksort($index, SORT_STRING);
    makeDirectory($output);
    $json = json_encode((object) $index, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $json = preg_replace_callback('/^ +/m', static fn (array $spaces): string => str_repeat(' ', intdiv(strlen($spaces[0]), 4)), $json);
    putEmulatedResource($indexPath, $json."\n");
    printf("%d/%d unpacked by the original routine into %s/unpacked\n", count($selected) - $failures, count($selected), $directory);

    return $failures === 0 ? 0 : 1;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        exit(unpackResources($argv));
    } catch (\Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        exit(1);
    }
}
