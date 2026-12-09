<?php

declare(strict_types=1);

namespace Hellcats\QA;

use Throwable;

use const Hellcats\ResEdit\CORPUS;

use function Hellcats\MacResources\readFile;
use function Hellcats\ResEdit\resourceDocument;

require_once __DIR__.'/cli_test.php';
require_once dirname(__DIR__).'/resedit.php';

function checkResourceInventory(string $root): array
{
    // Verify that the checked-in JSON equals the decoder's current output before testing it.
    expectText(runSuccess($root, [PHP_BINARY, "$root/tools/resedit.php", 'verify']),
        '119 resources, 30 types, all binaries and metadata verified');
    $inventory = resourceDocument("$root/".CORPUS.'/inventory.json');
    expectSame(count($inventory->resources), 119, 'Curated resource count');
    expectSame($inventory->supporting_file_count, 13, 'Supporting file count');
    $required = explode(' ', 'ALRT BNDL CNTL CODE DATA DITL DLOG DREL FREF HEL1 HELL ICN# ICON MDPL MENU PICT SIZE STR# TEXT ZERO cicn clut icI4 icI8 ics# ics4 ics8 snds styl vers');
    expectSame($inventory->resource_types, $required, 'Curated resource type order');

    $records = $unknown = $exports = $differs = $types = [];
    foreach ($inventory->resources as $entry) {
        $record = resourceDocument("$root/$entry->metadata_path");
        $evidence = $record->evidence;
        $key = $record->resource->key;
        $records[$key] = $record;
        $types[$record->resource->type] = true;
        expectSame($evidence->binary_path, $entry->binary_path, "Inventory binary path for $key");
        expectSame($evidence->sha256, hash('sha256', readFile("$root/$evidence->binary_path")), "Payload fingerprint for $key");
        expectSame($evidence->source_version, '1.0.3', "Evidence version for $key");
        expectSame($evidence->source_container, 'sources/mac-os-9/Hellcats_1_0_3.dsk', "Evidence disk for $key");
        expectSame(array_diff((array) $record->claims, ['PROVEN', 'VERIFIED', 'INFERRED', 'UNKNOWN']), [], "Evidence claims for $key");
        expectSame($record->decoded->consumed_bytes + $record->decoded->trailing_bytes,
            $evidence->binary_size, "Decoder accounts for every byte of $key");
        if ($record->claims->decoded_structure === 'UNKNOWN') {
            $unknown[] = $key;
        }
        if (!in_array($evidence->resedit_export_status, [null, 'identical'], true)) {
            $exports[$key] = $evidence->resedit_export_status;
        }
        if ($record->version_1_0_4->status === 'differs') {
            $differs[] = $key;
        }
    }
    expectSame(array_keys($types), $required, 'All curated types have evidence records');
    expectSame($unknown, ['MDPL:128'], 'Unresolved resource structure');
    expectSame($exports, ['DITL:135' => 'truncated: the first 536 of 544 bytes'], 'Known truncated export');
    sort($differs, SORT_STRING);
    $expectedDiffers = ['CODE:2', 'HEL1:127', 'HEL1:128', 'vers:1'];
    foreach ([2186, 13493, 15490, 16059, 16815, 21266, 24100, 25233] as $id) {
        $expectedDiffers[] = "snds:$id";
    }
    sort($expectedDiffers, SORT_STRING);
    expectSame($differs, $expectedDiffers, 'Explicit version 1.0.4 differences');
    foreach (['CODE:2' => [19994, 24832], 'snds:25233' => [2947, 6226]] as $key => $sizes) {
        $record = $records[$key];
        expectSame([$record->evidence->binary_size, $record->version_1_0_4->size], $sizes, "Version sizes for $key");
    }

    return $records;
}

function checkCoreResources(array $records): void
{
    expectSame($records['ALRT:259']->decoded->properties->ditl_id, 259, 'Alert dialog link');
    $map = $records['DITL:137']->decoded->elements;
    expectSame(count($map), 16, 'Mission map item count');
    expectSame($map[7]->descriptive_identity, 'mission map custom drawing region', 'Mission map drawing region');
    $palette = $records['clut:999']->decoded->elements;
    expectSame(count($palette), 16, 'Palette colour count');
    expectSame($palette[10]->hex_rgb8, '#217B31', 'Palette colour');
    expectSame($records['vers:1']->decoded->properties->version, '1.0.3', 'Version resource');

    $code = $records['CODE:0']->decoded;
    expectSame($code->properties->jump_table_entry_count, 175, 'CODE 0 jump-table count');
    expectSame($code->elements[0]->a5_offset, 0x20, 'First CODE 0 jump-table slot');
    foreach ($code->elements as $entry) {
        if ($entry->kind === 'loadseg_jump_table_entry') {
            expectSame($entry->target_file_offset, $entry->stored_tail + 4, 'Decode CODE 0 loader offset');
        }
    }
    $menu = $records['MENU:2']->decoded->elements;
    expectSame($menu[5]->command_handler_status, 'VERIFIED', 'Mission map command handler evidence');
    expectText($menu[5]->command_handler, 'mission map');
    expectSame($menu[8]->command_handler_status, 'VERIFIED', 'File menu handler evidence');

    $dialog = $records['DITL:135'];
    expectSame($dialog->evidence->binary_size, 544, 'Complete dialog size from disk');
    expectSame($dialog->decoded->properties->parse_complete, true, 'Complete dialog decode');
    $last = $dialog->decoded->elements[array_key_last($dialog->decoded->elements)];
    expectSame([$last->index, $last->item_type], [9, 'editable_text'], 'Recovered item identity');
    $bounds = (array) $last->bounds;
    ksort($bounds);
    expectSame($bounds, ['bottom' => 247, 'height' => 17, 'left' => 31, 'right' => 221, 'top' => 230, 'width' => 190],
        'Recovered item bounds');
}

function checkCodeZero(string $root, array $records): void
{
    $base = "$root/".CORPUS.'/CODE/ID00';
    preg_match_all(
        '/DAT_000000(?:00_above_a5_size|04_below_a5_size|08_jump_table_size|0c_jump_table_a5_offset) = 0x([0-9a-f]+)/',
        readFile($base.'.c'), $header);
    preg_match_all('/\{0x([0-9a-f]{4}),0x([0-9a-f]{4}),0x([0-9a-f]{4}),0x([0-9a-f]{4})\}/',
        readFile($base.'.c'), $table, PREG_SET_ORDER);
    $rebuilt = pack('N*', ...array_map(hexdec(...), $header[1]));
    foreach ($table as $row) {
        $rebuilt .= pack('n*', ...array_map(hexdec(...), array_slice($row, 1)));
    }
    expectSame($rebuilt, readFile($base.'.bin'), 'C transcription reconstructs CODE 0 byte for byte');

    preg_match_all('/\{\s*(\d+),0x([0-9a-f]+),0x([0-9a-f]+),(\d+),0x([0-9a-f]+),0x([0-9a-f]+),/',
        readFile($base.'.decomp.c'), $semantic, PREG_SET_ORDER);
    $decoded = array_map(static fn (array $row): array =>
        [(int) $row[1], hexdec($row[2]), hexdec($row[3]), (int) $row[4], hexdec($row[5]), hexdec($row[6])], $semantic);
    $expected = [];
    foreach ($records['CODE:0']->decoded->elements as $entry) {
        if ($entry->kind === 'loadseg_jump_table_entry') {
            $expected[] = [$entry->index, $entry->record_file_offset, $entry->a5_offset, $entry->segment_id,
                $entry->stored_tail, $entry->target_file_offset];
        }
    }
    expectSame($decoded, $expected, 'Semantic CODE 0 table matches generated metadata');
}

function checkMediaAndLinks(array $records): void
{
    $sound = $records['snds:19330'];
    $properties = $sound->decoded->properties;
    expectSame([$properties->compression, $properties->channels, $properties->sample_width_bits], ['none', 1, 8],
        'Structural PCM decode');
    expect($properties->sample_rate_hz > 22000, 'Decoded sample rate');
    $contexts = array_unique(array_column($sound->type_code_references, 'function_or_context'));
    sort($contexts);
    expectSame($contexts, ['load_named_sound_into_slot', 'play_named_sound_async', 'release_sound_slots', 'show_mission_summary_dialog'],
        'Sound call-site evidence');

    $icons = ['ICON:128', 'ICN#:128', 'ICN#:129', 'ics#:128', 'ics#:129'];
    foreach ([...range(256, 261), ...range(512, 519)] as $id) {
        $icons[] = "cicn:$id";
    }
    foreach ($icons as $key) {
        $comparison = $records[$key]->decoded->properties->png_pixel_comparison;
        expectSame([$comparison->status, $comparison->differing_pixels], ['pixel_exact', 0], "Exact PNG pixels for $key");
    }
    foreach ($records as $source => $record) {
        foreach ($record->relationships->outgoing as $link) {
            expect(!property_exists($link, 'target_status'), "Resolved target for $source");
            $reverse = array_filter($records[$link->target]->relationships->incoming, static fn (object $back): bool =>
                $back->source === $source && $back->kind === $link->kind);
            expect($reverse !== [], "Bidirectional relationship for $source");
        }
    }
}

function checkResourceCli(string $root): void
{
    $command = [PHP_BINARY, "$root/tools/resedit.php"];
    $run = static fn (string ...$arguments): string => runSuccess($root, [...$command, ...$arguments]);
    expectText($run('search', 'Mission Navigation'), 'DITL:137');
    $inspect = json_decode($run('inspect', 'DITL', '137', '--detail'), true, flags: JSON_THROW_ON_ERROR);
    $item = json_decode($run('item', 'DITL', '137', '5'), true, flags: JSON_THROW_ON_ERROR);
    expectSame($item['item'], $inspect['decoded']['elements'][4], 'Item command selects decoded element with index 5');
    expectText($run('raw', 'ALRT', '259', '--offset', '0x1', '--length', '3'), 'bytes 0x1:0x4');
    [$status, , $error] = runCommand($root, [...$command, 'raw', 'ALRT', '259', '--length', '-1']);
    expectSame($status, 1, 'Invalid raw byte range rejected');
    expectText($error, 'invalid raw range');
}

try {
    $root = dirname(__DIR__, 2);
    $records = checkResourceInventory($root);
    checkCoreResources($records);
    checkCodeZero($root, $records);
    checkMediaAndLinks($records);
    checkResourceCli($root);
    echo "PASS ResEdit resource inventory, binary evidence, decoders, relationships and CLI\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
