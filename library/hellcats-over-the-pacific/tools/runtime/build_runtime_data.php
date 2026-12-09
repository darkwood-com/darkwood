<?php

declare(strict_types=1);

use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\u16;
use function Hellcats\MacResources\u32;
use function Hellcats\MacResources\writeFile;

require_once dirname(__DIR__).'/decomp/c_source.php';

const RUNTIME_DATA = 'godot/original/mac/data/';
const CODE_ZERO = 'sources/resedit-1-0-3/CODE/ID00.bin';
const RUNTIME_SCENERY = 'sources/mac-os-9/Pacific Conflict';

function runtimeJson(string $path): array
{
    return json_decode(readFile($path), true, flags: JSON_THROW_ON_ERROR);
}

function encodeRuntimeJson(array|object $data, bool $unicode = false): string
{
    $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;
    if ($unicode) {
        $flags |= JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS;
    }
    $json = json_encode($data, $flags);

    return preg_replace_callback('/^ +/m', static fn (array $match): string => str_repeat(' ', intdiv(strlen($match[0]), 4)), $json)."\n";
}

function buildRuntimeData(string $root): array
{
    $ported = $segments = $overlay = [];
    foreach (runtimeJson($root.'/godot/original/mappings/functions.json')['functions'] as $row) {
        $file = basename($row['target_file']);
        $offset = hexdec($row['source_address']);
        $method = $row['target_function'];
        if (preg_match('/^ID0(\d)/', $file, $segment)) {
            $id = (int) $segment[1];
            $ported[$id][$offset] = [$file, $method];
            if ($id !== 0) {
                $segments[$id]['0x'.dechex($offset)] = $method;
            }
        }
        if (str_ends_with($row['target_file'], 'pacific_conflict.gd')) {
            $overlay[$offset - 0x20] = $method;
        }
    }

    $code = readFile($root.'/'.CODE_ZERO);
    $size = u32($code, 8);
    $offset = u32($code, 12);
    if ($size > strlen($code) - 16 || $size % 8 !== 0) {
        throw new RuntimeException('Invalid CODE 0 jump table size.');
    }
    $entries = [];
    for ($index = 0; $index < $size; $index += 8) {
        $target = u16($code, 16 + $index) + 4;
        $segment = u16($code, 20 + $index);
        [$file, $method] = $ported[$segment][$target] ?? [null, null];
        $entries[] = [
            'a5_offset' => $offset + $index + 2,
            'segment' => $segment,
            'target' => $target,
            'port' => $file,
            'method' => $method,
            'pascal' => $segment === 9,
        ];
    }
    $jumpTable = [
        'source' => CODE_ZERO,
        'above_a5' => u32($code, 0),
        'below_a5' => u32($code, 4),
        'jump_table_offset' => $offset,
        'entries' => $entries,
    ];

    // Also map secondary entries documented immediately before a ported function.
    $lines = explode("\n", sourceText($root.'/godot/original/port/pacific_conflict.gd'));
    foreach ($lines as $index => $line) {
        if (!preg_match('/^## 0x([0-9a-f]+)[:( ]/', $line, $match)
            || hexdec($match[1]) < 0x20 || str_starts_with($lines[$index - 1] ?? '', '##')) {
            continue;
        }
        foreach (array_slice($lines, $index + 1, 29) as $next) {
            if (preg_match('/^func ([a-z_0-9]+)\(/', $next, $method)) {
                $overlay[hexdec($match[1]) - 0x20] ??= $method[1];
                break;
            }
            if (!str_starts_with($next, '##')) {
                break;
            }
        }
    }
    ksort($overlay, SORT_NUMERIC);
    $overlayMethods = [];
    foreach ($overlay as $address => $method) {
        $overlayMethods['0x'.dechex($address)] = $method;
    }

    ksort($segments, SORT_STRING);
    foreach ($segments as &$methods) {
        ksort($methods, SORT_STRING);
    }
    unset($methods);

    $resources = [];
    foreach (glob($root.'/sources/resedit-1-0-3/*/*.json') ?: [] as $path) {
        $folder = basename(dirname($path));
        if ($folder !== 'CODE') {
            $resource = runtimeJson($path)['resource'] ?? [];
            if (isset($resource['original_macintosh_name']) && $resource['original_macintosh_name'] !== '') {
                $resources[] = [
                    'type' => $resource['original_fourcc'] ?? $folder,
                    'folder' => $folder,
                    'id' => $resource['id'],
                    'name' => $resource['original_macintosh_name'],
                ];
            }
        }
    }

    return [
        'jump_table.json' => encodeRuntimeJson($jumpTable),
        'scenery/Pacific Conflict' => readFile($root.'/'.RUNTIME_SCENERY),
        'resource_names.json' => encodeRuntimeJson($resources, true),
        'overlay_methods.json' => encodeRuntimeJson((object) $overlayMethods),
        'segment_methods.json' => encodeRuntimeJson((object) $segments),
    ];
}

function runtimeDataCommand(string $root, array $args): int
{
    if (in_array('--help', $args, true) || in_array('-h', $args, true)) {
        echo "Usage: php tools/runtime/build_runtime_data.php [--check]\n";
        return 0;
    }
    if ($args !== [] && $args !== ['--check']) {
        fwrite(STDERR, "Usage: php tools/runtime/build_runtime_data.php [--check]\n");
        return 2;
    }
    $files = buildRuntimeData($root);
    $stale = false;
    foreach ($files as $name => $data) {
        $relative = RUNTIME_DATA.$name;
        $path = $root.'/'.$relative;
        if ($args === []) {
            $directory = dirname($path);
            if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
                throw new RuntimeException("Cannot create the runtime data directory for $relative.");
            }
            writeFile($path, $data);
        } elseif (!is_file($path) || readFile($path) !== $data) {
            echo "FAIL stale: $relative\n";
            $stale = true;
        }
    }
    if ($args !== []) {
        if (!$stale) {
            echo "PASS game runtime data is up to date\n";
        }
        return (int) $stale;
    }

    $entries = json_decode($files['jump_table.json'], true, flags: JSON_THROW_ON_ERROR)['entries'];
    printf("jump table: %d entries, %d ported\n", count($entries), count(array_filter(array_column($entries, 'method'))));

    return 0;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        exit(runtimeDataCommand(dirname(__DIR__, 2), array_slice($argv, 1)));
    } catch (RuntimeException | JsonException $exception) {
        fwrite(STDERR, $exception->getMessage().PHP_EOL);
        exit(1);
    }
}
