<?php

declare(strict_types=1);

namespace Fury\Emu;

use RuntimeException;
use function Fury\Tools\makeDirectory;

require_once __DIR__.'/mac68k.php';
require_once __DIR__.'/../cli.php';

const SKY = -0x4628;
const SKY_ROWS = 0x340;

/** Run CODE 5:0x69c with the level's actual palette and the 8-bit setup from CODE 3:0x141a. */
function emulateLevelSky(string $extracted, int $level): array
{
    $map = resourceBytes("$extracted/unpacked/QMAP/$level.bin");
    $graphicsSet = unpack('n', $map, 0x1f18)[1];
    $paletteId = 1000 + $graphicsSet;
    $original = resourceBytes("$extracted/datafork/pltt/$paletteId.bin");

    $mac = new Mac68k($extracted);
    $mac->write($mac->a5(-0x544a), pack('n', $level));
    $mac->write($mac->a5(-0x51aa), pack('n', 8));
    $mac->writeLong($mac->a5(-0x464e), $mac->newPointer(0x900));
    $mac->writeLong($mac->a5(-0x464a), $mac->newPointer(0x800));
    $mac->write($mac->a5(SKY), str_repeat("\0", SKY_ROWS));
    $palette = $mac->newHandle(strlen($original));
    $mac->write($mac->readLong($palette), $original);
    $mac->writeLong($mac->a5(-0x5db8), $palette);

    $log = [];
    $mac->trapWord(0xaa96, static function (Mac68k $cpu) use ($palette): void {
        $cpu->pascalArguments([4]); // GetPalette(window) returns the palette handle.
        $cpu->writeLong($cpu->register(Mac68k::A7), $palette);
    });
    $mac->trapWord(0xa02e, static function (Mac68k $cpu): void {
        $cpu->write($cpu->register(Mac68k::A1), $cpu->read($cpu->register(Mac68k::A0), $cpu->register(Mac68k::D0)));
        $cpu->setRegister(Mac68k::D0, 0);
    });
    $mac->trapWord(0xaa3f, static function (Mac68k $cpu) use (&$log): void {
        [$start, $count] = $cpu->pascalArguments([2, 2, 4]);
        $log[] = ['SetEntries', $start, $count];
    });
    $mac->trapWord(0xaa94, static function (Mac68k $cpu) use (&$log): void {
        $cpu->pascalArguments([4]);
        $log[] = ['ActivatePalette'];
    });

    $mac->call(5, 0x69c);
    $sky = array_values(unpack('C*', $mac->read($mac->a5(SKY), SKY_ROWS)));
    $colours = $mac->read($mac->readLong($palette), strlen($original));
    $entries = unpack('n', $colours)[1];
    $rgb = $changed = [];
    for ($index = 0; $index < $entries; ++$index) {
        $offset = 16 + 16 * $index;
        $rgb[] = array_values(array_map(static fn (int $component): int => $component >> 8, unpack('n3', $colours, $offset)));
        if (substr($colours, $offset, 6) !== substr($original, $offset, 6)) {
            $changed[] = $index;
        }
    }

    return [
        'level' => $level, 'graphics_set' => $graphicsSet, 'pltt' => $paletteId, 'sky_rows' => $sky, 'palette_rgb8' => $rgb,
        'palette_changed' => $changed, 'traps' => $log,
    ];
}

function generateLevelSkies(array $arguments): int
{
    if (count($arguments) < 2 || in_array($arguments[1], ['-h', '--help'], true)) {
        echo "Usage: php tools/emu/level_sky.php EDITION [LEVEL ...]\n";

        return isset($arguments[1]) ? 0 : 2;
    }
    $extracted = dirname(__DIR__, 2)."/sources/extracted/{$arguments[1]}";
    requireRoutineWord("$extracted/CODE/5.bin", 0x69c, 0x4e56, 'The sky builder');
    $levels = array_map('intval', array_slice($arguments, 2));
    if ($levels === []) {
        $levels = array_map(static fn (string $path): int => (int) pathinfo($path, PATHINFO_FILENAME), glob("$extracted/unpacked/QMAP/*.bin"));
        sort($levels, SORT_NUMERIC);
    }
    $output = "$extracted/sky";
    makeDirectory($output);
    $failures = 0;
    foreach ($levels as $level) {
        try {
            $result = emulateLevelSky($extracted, $level);
        } catch (RuntimeException $error) {
            ++$failures;
            echo "level $level: FAILED {$error->getMessage()}\n";
            continue;
        }
        // The schema's fixed keys and trap names contain no separators. Preserve the existing
        // one-line report's spaces after JSON separators.
        $json = str_replace([',', ':'], [', ', ': '], json_encode($result, JSON_THROW_ON_ERROR));
        putEmulatedResource("$output/$level.json", $json."\n");
        $traps = implode(', ', array_map(static fn (array $trap): string => "'{$trap[0]}'", $result['traps']));
        printf("level %d: set %d, sky indices %d..%d, %d palette entries changed, traps [%s]\n", $level, $result['graphics_set'],
            min($result['sky_rows']), max($result['sky_rows']), count($result['palette_changed']), $traps);
    }

    return $failures === 0 ? 0 : 1;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        exit(generateLevelSkies($argv));
    } catch (\Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        exit(1);
    }
}
