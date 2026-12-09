#!/usr/bin/env php
<?php

declare(strict_types=1);

use function Hellcats\MacResources\appleDoubleResourceFork;
use function Hellcats\MacResources\bytesAt;
use function Hellcats\MacResources\find;
use function Hellcats\MacResources\macRoman;
use function Hellcats\MacResources\parseResourceFork;
use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\u16;
use function Hellcats\MacResources\u32;
use function Hellcats\MacResources\writeFile;

require __DIR__.'/resource_fork.php';

const BASE_DISK = 'sources/mac-os-9/Hellcats_1_0_3.dsk';
const UPDATER_DISK = 'sources/mac-os-9/Version_1_0_4.dsk';
const REFERENCE_FORK = 'sources/mac-os-9/Hellcats_1_0_4.appledouble';
const DELTA = 'sources/hellcats-1-0-4';
const SCRIPT_RECORDS = 0xB0;
const UPDATER_RECORD = "\x01\x03\x80\x00";
const NEW_ROUTINES = [
    '0x4e1a' => "sound_double_back (Pascal, RTD #8): mixes the four channels into the next buffer; base of the driver's data",
    '0x4fa6' => "alloc_sound_buffer_node (1.0.4): pops and fills a node of a channel's free list",
    '0x5006' => 'init_sound_system (1.0.4): SndNewChannel, primes the buffers, SndPlayDoubleBuffer',
    '0x51fe' => 'play_sample_on_channel (1.0.4)',
    '0x52f4' => 'enqueue_sample_on_channel (1.0.4)',
    '0x541e' => 'set_sound_playback_rate (1.0.4)',
    '0x547c' => 'release_channel_loop (1.0.4)',
    '0x5506' => 'silence_sound_channel (1.0.4)',
    '0x5568' => 'is_channel_playing (1.0.4)',
    '0x55ba' => 'shutdown_sound (1.0.4): SndDisposeChannel, DisposePtr',
    '0x5634' => 'empty routine (RTS)',
];

function updaterScript(string $data): array
{
    $installs = [];
    $size = strlen($data);
    for ($offset = SCRIPT_RECORDS; $offset + 10 <= $size; $offset += 10) {
        $record = bytesAt($data, $offset, 10);
        if (!str_starts_with($record, UPDATER_RECORD)) {
            throw new RuntimeException(sprintf('unexpected script record at 0x%x: %s', $offset, bin2hex($record)));
        }
        $type = macRoman(substr($record, 4, 4));
        $id = signedWord($record, 8);
        $installs[] = "$type:$id";
    }
    if ($offset !== $size) {
        throw new RuntimeException('trailing bytes after the script records');
    }

    return [
        'source_name' => macRoman(bytesAt($data, 1, ord($data[0]))),
        'source_type' => macRoman(bytesAt($data, 0x40, 8)),
        'target_name' => macRoman(bytesAt($data, 0x49, ord($data[0x48]))),
        'target_type' => macRoman(bytesAt($data, 0x68, 8)),
        'date_word_0x74' => sprintf('0x%08x', u32($data, 0x74)), 'installs' => $installs,
    ];
}

function signedWord(string $bytes, int $offset): int
{
    $value = u16($bytes, $offset);

    return $value >= 0x8000 ? $value - 0x10000 : $value;
}

function indexedFork(string $fork): array
{
    $files = [];
    foreach (parseResourceFork($fork) as $entry) {
        $files[$entry['type'].':'.$entry['id']] = $entry;
    }

    return $files;
}

function rebuildUpdatedFork(string $root): array
{
    $base = indexedFork(find("$root/".BASE_DISK, 'Hellcats:Hellcats:Hellcats')['rsrc']);
    $updater = find("$root/".UPDATER_DISK, 'Update to v1.0.4:Hellcats 1.0.3 --> 1.0.4');
    $plan = updaterScript($updater['data']);
    $payloads = [];
    foreach (parseResourceFork($updater['rsrc']) as $entry) {
        if (!str_starts_with($entry['name'] ?? '', '1-')) {
            continue;
        }
        $rawType = iconv('UTF-8', 'MACINTOSH', $entry['type']);
        if ($rawType === false || strlen($rawType) !== 4) {
            throw new RuntimeException('Cannot decode updater resource type');
        }
        $entry['type'] = macRoman($rawType ^ "\1\1\1\1");
        $payloads[$entry['type'].':'.$entry['id']] = $entry;
    }
    $listed = array_fill_keys($plan['installs'], true);
    foreach ($listed as $key => $_) {
        if (!isset($payloads[$key])) {
            throw new RuntimeException("the script installs $key but the updater carries no payload for it");
        }
    }
    $rebuilt = $base;
    foreach ($payloads as $key => $entry) {
        $name = substr($entry['name'], 2);
        $entry['name'] = $name !== '' ? $name : (isset($listed[$key]) ? ($base[$key]['name'] ?? null) : null);
        $rebuilt[$key] = $entry;
    }

    return [$base, $rebuilt, $payloads, $plan, $listed];
}

function referenceFork(string $path): array
{
    [$fork] = appleDoubleResourceFork($path);

    return indexedFork($fork);
}

function compareUpdatedFork(array $base, array $rebuilt, array $payloads, array $reference): array
{
    $entries = $rebuilt + $reference;
    uasort($entries, static fn (array $a, array $b): int => strcmp($a['type'], $b['type']) ?: ($a['id'] <=> $b['id']));
    $rows = [];
    foreach ($entries as $key => $entry) {
        $mine = $rebuilt[$key]['payload'] ?? null;
        $theirs = $reference[$key]['payload'] ?? null;
        $rows[] = [
            'type' => $entry['type'], 'id' => $entry['id'],
            'status' => match (true) {
                $theirs === null => 'only_in_rebuild',
                $mine === null => 'only_in_appledouble',
                $mine === $theirs => 'identical',
                default => 'differs',
            },
            'installed_by_updater' => isset($payloads[$key]),
            'changed_from_1_0_3' => $mine !== null && $mine !== ($base[$key]['payload'] ?? null),
            'sha256' => $mine === null ? null : hash('sha256', $mine),
        ];
    }

    return $rows;
}

function code2Patch(string $root, string $old, string $new): array
{
    $inventory = json_decode(readFile("$root/docs/DECOMPILATION_INVENTORY.json"), true, flags: JSON_THROW_ON_ERROR);
    $functions = [];
    foreach ($inventory['functions'] as $entry) {
        if ($entry['segment'] === 'ID02') {
            $functions[] = [hexdec($entry['original_address']), $entry['semantic_name'] ?: $entry['original_function']];
        }
    }
    usort($functions, static fn (array $a, array $b): int => ($a[0] <=> $b[0]) ?: strcmp($a[1], $b[1]));
    if ($functions === [] || strlen($new) < strlen($old)) {
        throw new RuntimeException('CODE 2 requires its function inventory and complete updated bytes');
    }
    $same = 0;
    $patched = [];
    foreach ($functions as $index => [$start, $name]) {
        $end = $functions[$index + 1][0] ?? strlen($old);
        $before = substr($old, $start, $end - $start);
        $after = substr($new, $start, $end - $start);
        if ($before === $after) {
            ++$same;
            continue;
        }
        $count = strlen(str_replace("\0", '', $before ^ $after));
        $entry = ['function' => $name, 'offset' => sprintf('0x%x', $start), 'changed_bytes' => $count];
        if (str_starts_with($after, "\x4e\xfa") && substr($before, 4) === substr($after, 4)) {
            $entry['jmp_to'] = sprintf('0x%x', $start + 2 + signedWord($new, $start + 2));
            $entry['overwritten'] = bin2hex(substr($old, $start, 4));
        }
        $patched[] = $entry;
    }

    return [
        'old_size' => strlen($old), 'new_size' => strlen($new), 'unchanged_functions' => $same,
        'prefix_unchanged' => substr($old, 0, $functions[0][0]) === substr($new, 0, $functions[0][0]),
        'patched_functions' => $patched,
        'appended' => [
            'start' => sprintf('0x%x', strlen($old)), 'end' => sprintf('0x%x', strlen($new)),
            'size' => strlen($new) - strlen($old), 'old_bytes_kept_below' => str_starts_with($new, $old) ? true : null,
        ],
    ];
}

function updateExpectations(array $report): array
{
    $errors = [];
    foreach ($report['resources'] as $row) {
        ['type' => $type, 'id' => $id, 'status' => $status] = $row;
        if ($status === 'identical' || ($type === 'HEL1' && in_array($id, [127, 128], true) && $status === 'differs')
            || ($type === 'HEL2' && $status === 'only_in_appledouble')) {
            continue;
        }
        $errors[] = "$type:$id $status";
    }
    $patch = $report['code2'];
    if (!$patch['prefix_unchanged']) {
        $errors[] = "CODE 2's bytes before its first function changed";
    }
    foreach ($patch['patched_functions'] as $function) {
        $target = hexdec($function['jmp_to'] ?? '0');
        if ($target < $patch['old_size'] || $target >= $patch['new_size']) {
            $errors[] = "CODE 2 {$function['function']} changed beyond a jump into the appended code";
        }
    }

    return $errors;
}

function updateJson(array $report): string
{
    $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

    return preg_replace_callback('/^ +/m', static fn (array $match): string => str_repeat(' ', intdiv(strlen($match[0]), 2)), $json)."\n";
}

function deltaFiles(string $root, array $rebuilt, array $report, array $listed): array
{
    $files = $rows = $routines = [];
    foreach ($report['resources'] as $row) {
        if (!$row['changed_from_1_0_3']) {
            continue;
        }
        $type = $row['type'];
        $id = $row['id'];
        $key = "$type:$id";
        $entry = $rebuilt[$key];
        $folder = $type === 'snd ' ? 'snds' : $type;
        $path = DELTA.'/' . ($type === 'CODE' ? sprintf('CODE/ID%02d.bin', $id) : "$folder/$id.bin");
        $files[$path] = $entry['payload'];
        $rows[] = [
            'key' => $key, 'path' => $path, 'name' => $entry['name'],
            'attributes' => sprintf('0x%02X', $entry['attributes']), 'size' => strlen($entry['payload']),
            'sha256' => $row['sha256'], 'change' => isset($listed[$key]) ? "listed by the updater's script" : 'carried, not listed',
        ];
    }
    foreach (NEW_ROUTINES as $offset => $role) {
        $routines[] = ['offset' => $offset, 'role' => $role];
    }
    // Historical provenance is part of the checked-in manifest's bytes.
    $files[DELTA.'/manifest.json'] = updateJson([
        'schema' => 'hellcats-version-delta-v1', 'version' => '1.0.4', 'base_version' => '1.0.3',
        'base' => 'sources/resedit-1-0-3', 'generated_by' => 'tools/mac_resources/update_1_0_4.py --write',
        'sources' => [BASE_DISK => hash_file('sha256', "$root/".BASE_DISK), UPDATER_DISK => hash_file('sha256', "$root/".UPDATER_DISK)],
        'resources' => $rows, 'code2' => $report['code2'], 'new_routines' => $routines,
        'data_area' => ['start' => '0x5636', 'end' => '0x6100'],
        'unchanged' => 'every other resource equals sources/resedit-1-0-3 (update_1_0_4.py --check)',
    ]);

    return $files;
}

function verifyDelta(string $root, array $files): array
{
    $errors = [];
    foreach ($files as $relative => $bytes) {
        $path = "$root/$relative";
        if (!is_file($path) || readFile($path) !== $bytes) {
            $errors[] = "$relative missing or stale; rerun --write";
        }
    }
    if (is_dir("$root/".DELTA)) {
        $extra = [];
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/".DELTA, FilesystemIterator::SKIP_DOTS));
        foreach ($entries as $entry) {
            $relative = substr($entry->getPathname(), strlen($root) + 1);
            if ($entry->isFile() && !isset($files[$relative]) && !str_ends_with($relative, '.decomp.c')) {
                $extra[] = $relative;
            }
        }
        sort($extra, SORT_STRING);
        foreach ($extra as $relative) {
            $errors[] = "$relative is not part of the 1.0.4 delta";
        }
    }

    return $errors;
}

function updaterMain(string $root, array $args): int
{
    if ($args === ['--help'] || $args === ['-h']) {
        echo "Usage: php tools/mac_resources/update_1_0_4.php [--check | --write]\nRebuild and compare the Hellcats 1.0.4 resource delta from the original disks.\n";

        return 0;
    }
    if (array_diff($args, ['--check', '--write'])) {
        fwrite(STDERR, "Usage: php tools/mac_resources/update_1_0_4.php [--check | --write]\n");

        return 2;
    }
    [$base, $rebuilt, $payloads, $plan, $listed] = rebuildUpdatedFork($root);
    $carried = array_keys(array_diff_key($payloads, $listed));
    sort($carried, SORT_STRING);
    $report = [
        'resources' => compareUpdatedFork($base, $rebuilt, $payloads, referenceFork("$root/".REFERENCE_FORK)),
        'script' => $plan,
        'code2' => code2Patch($root, $base['CODE:2']['payload'], $rebuilt['CODE:2']['payload']),
        'carried_not_listed' => $carried,
    ];
    if (!in_array('--write', $args, true) && !in_array('--check', $args, true)) {
        echo updateJson($report);

        return 0;
    }
    $errors = updateExpectations($report);
    $files = deltaFiles($root, $rebuilt, $report, $listed);
    if (in_array('--write', $args, true) && $errors === []) {
        foreach ($files as $relative => $bytes) {
            $path = "$root/$relative";
            $parent = dirname($path);
            if (!is_dir($parent) && !mkdir($parent, 0755, true) && !is_dir($parent)) {
                throw new RuntimeException("Cannot create $parent");
            }
            if (!is_file($path) || readFile($path) !== $bytes) {
                writeFile($path, $bytes);
            }
        }
        printf("wrote %d files under %s\n", count($files), DELTA);

        return 0;
    }
    $errors = [...$errors, ...verifyDelta($root, $files)];
    $changed = [];
    $identical = 0;
    foreach ($report['resources'] as $row) {
        if ($row['changed_from_1_0_3']) {
            $changed[] = $row['type'].':'.$row['id'];
        }
        if ($row['status'] === 'identical') {
            ++$identical;
        }
    }
    sort($changed, SORT_STRING);
    $patch = $report['code2'];
    printf("%s 1.0.4 rebuild: %d resources installed, %d changed from 1.0.3 (%s); %d identical to the AppleDouble 1.0.4; CODE 2: %d functions unchanged, %d entered by a JMP into %d appended bytes\n",
        $errors === [] ? 'PASS' : 'FAIL', count($plan['installs']), count($changed), implode(', ', $changed), $identical,
        $patch['unchanged_functions'], count($patch['patched_functions']), $patch['appended']['size']);
    foreach ($errors as $error) {
        echo " - $error\n";
    }

    return (int) ($errors !== []);
}

try {
    exit(updaterMain(dirname(__DIR__, 2), array_slice($argv, 1)));
} catch (RuntimeException|ValueError|JsonException|OutOfBoundsException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
