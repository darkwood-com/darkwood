<?php

declare(strict_types=1);

namespace Hellcats\Leyte\Fixtures\Id02;

use Throwable;

use function Hellcats\Leyte\Fixtures\outputCases;
use function Hellcats\Leyte\Fixtures\recordCases;

use const Hellcats\Original\SEGMENT_A5 as A5;
use const Hellcats\Original\SEGMENT_STACK_TOP as STACK_TOP;

require_once __DIR__.'/reconstructed_fixtures.php';

const IMAGE = 0x15000;
const BLOCK = 0x16000;
const ENTRY_OFF = 0x100;
const ROUTINES = [
    'labs_jt' => 0x1e,
    'strlen_jt' => 0x3e8,
    'reset_overlay_state' => 0x245a,
    'apply_settings_to_live_options' => 0x2db2,
    'apply_display_palettes' => 0x54b8,
    'main' => 0x37d2,
    'initialize_application' => 0x32d8,
    'install_overlay_service_table' => 0x1e58,
    'import_settings_from_resource_file' => 0x3082,
    'convert_imported_pilots' => 0x31d8,
    'open_preferences_file' => 0x2f42,
    'scan_display_devices' => 0x24c8,
    'configure_display_from_main_device' => 0x2b48,
    'layout_game_window_and_view' => 0x2676,
    'poll_and_dispatch_event' => 0x370c,
    'redraw_main_window' => 0x5544,
    'rebuild_all_palette_index_maps' => 0x4e32,
    'build_palette_index_map' => 0x502c,
    'check_device_color_state_changed' => 0x53ac,
    'refresh_display_if_changed' => 0x2d60,
    'update_menu_items' => 0x38b2,
    'start_new_mission' => 0x3d38,
    'begin_overlay_session' => 0x45a,
    'end_overlay_session' => 0x4a4,
    'load_game_sounds' => 0x22ac,
    'restore_screen_globals' => 0x552a,
    'process_pending_update_events' => 0x54c8,
    'handle_update_event' => 0x54fe,
    'run_flight_session_leyte' => 0x4fc,
    'save_changed_settings' => 0x34d8,
    'quit_application' => 0x35e2,
    'redraw_panel_readouts_locked' => 0xab4,
    'draw_notched_frame_pair_marked_a5safe' => 0x127a,
    'draw_six_segment_indicator_a5safe' => 0x1516,
];
const REAL = [
    'configure_display_from_main_device' => [0x24c8],
    'rebuild_all_palette_index_maps' => [0x502c],
    'check_device_color_state_changed' => [0x502c],
    'update_menu_items' => [0x3ce4],
    'quit_application' => [0x34d8],
];
const WORD_RESULT = ['import_settings_from_resource_file', 'build_palette_index_map', 'labs_jt', 'strlen_jt'];
const H127 = 0x19a40;
const REC127 = 0x19b00;
const H128 = 0x19a50;
const HEL1 = 0x48454c31;
const MENU = 0x4d454e55;
const REC227 = 0x19000;
const REC228 = 0x19200;
const H227 = 0x19800;
const H228 = 0x19810;
const CTAB = 0x19900;
const POLL = 0x370c;
const READOUTS_HOOK = 0x17f00;
const FLIGHT_HOOKS = [-0x10b0 => 0x17900, -0x10ac => 0x17a00, -0x10c8 => 0x17b00, -0x10bc => 0x17c00,
    -0x10d0 => 0x17d00, -0x10cc => 0x17e00];
const SESSION_HOOKS = [-0x10c4 => 0x17600, -0x10c0 => 0x17700, -0x10b8 => 0x17800];
const MISSION_HOOK = 0x17500;
const HOOKS = [-0x10d4 => 0x17000, -0x1090 => 0x17100, -0x10d8 => 0x17200, -0x10e4 => 0x17300];
const SETTINGS_HANDLE = 0x18000;
const SETTINGS = 0x18010;
const STUBS = [
    ['jt', 0x252, [4], true, 4],
    ['trap', 0xa975, [], true, 4],
    ['addr', (IMAGE + ENTRY_OFF), [4, 4, 4], false, 0],
    ['local', 0x54b8, [], false, 0],
    ['local', 0x2db2, [], false, 0],
    ['local', 0x5544, [], false, 0],
    ['local', 0x4daa, [], false, 0],
    ['local', 0x4e32, [], false, 0],
    ['addr', HOOKS[-0x10d4], [], false, 0],
    ['addr', HOOKS[-0x1090], [], false, 0],
    ['addr', HOOKS[-0x10d8], [], false, 0],
    ['addr', HOOKS[-0x10e4], [], false, 0],
    ['trap', 0xa9f1, [4], true, 0],
    ['jt', 0x22a, [4], true, 4],
    ['jt', 0x1fa, [], false, 2],
    ['local', 0x32d8, [], false, 0],
    ['local', 0x1e58, [], false, 0],
    ['local', 0x3838, [], false, 0],
    ['local', 0x3d38, [], false, 0],
    ['local', POLL, [], false, 0],
    ['jt', 0x232, [], true, 0],
    ['jt', 0x2aa, [], true, 0],
    ['trap', 0xa86e, [4], true, 0],
    ['trap', 0xa8fe, [], true, 0],
    ['jt', 0x212, [2, 2], true, 0],
    ['trap', 0xa912, [], true, 0],
    ['trap', 0xa930, [], true, 0],
    ['trap', 0xa9cc, [], true, 0],
    ['trap', 0xa97b, [4], true, 0],
    ['trap', 0xa850, [], true, 0],
    ['jt', 0x20a, [2], true, 0],
    ['jt', 0x5d2, [], false, 0],
    ['jt', 0xc2, [], false, 2],
    ['trap', 0xa9f4, [], true, 0],
    ['local', 0x2f42, [], false, 0],
    ['jt', 0x202, [4, 2], true, 2],
    ['local', 0x24c8, [], false, 0],
    ['jt', 0x242, [4], true, 4],
    ['trap', 0xaa28, [], true, 4],
    ['trap', 0xa9a0, [2, 4], true, 4],
    ['trap', 0xa9c8, [2], true, 0],
    ['local', 0x356e, [], false, 0],
    ['local', 0x35e2, [], false, 0],
    ['jt', 0x262, [4], true, 4],
    ['trap', 0xa9ab, [4, 2, 4, 4], true, 0, [0 => 'pstr']],
    ['local', 0x3082, [], false, 2],
    ['local', 0x361c, [4, 4], false, 0],
    ['trap', 0xa9aa, [4], true, 0],
    ['trap', 0xa9b0, [4], true, 0],
    ['trap', 0xa9a2, [4], true, 0],
    ['local', 0x31d8, [], false, 0],
    ['local', 0x2b48, [], false, 0],
    ['trap', 0xa873, [4], true, 0],
    ['jt', 0x222, [], true, 4],
    ['trap', 0xa997, [4], true, 2, [0 => 'pstr']],
    ['trap', 0xa992, [4], true, 0],
    ['trap', 0xa99a, [2], true, 0],
    ['trap', 0xa998, [2], true, 0],
    ['jt', 0x272, [4], true, 4],
    ['jt', 0x2b2, [4, 4, 4], true, 0],
    ['jt', 0x26a, [4], true, 0],
    ['jt', 0x2da, [4, 4], true, 2],
    ['jt', 0x302, [2, 4], true, 2],
    ['jt', 0x30a, [2, 4], true, 2],
    ['jt', 0x2fa, [2, 4], true, 2],
    ['jt', 0x2e2, [2, 4], true, 2],
    ['trap', 0xa994, [], true, 2],
    ['trap', 0xa9b1, [4], true, 0, [0 => 'pstr']],
    ['trap', 0xa9af, [], true, 2],
    ['local', 0x2066, [4, 2], false, 0],
    ['trap', 0xaa2a, [], true, 4],
    ['trap', 0xaa29, [], true, 4],
    ['trap', 0xaa2b, [4], true, 4],
    ['jt', 0x31a, [], true, 2],
    ['trap', 0xa916, [4], true, 0],
    ['trap', 0xa915, [4], true, 0],
    ['local', 0x2676, [2, 2, 2, 2], false, 0],
    ['trap', 0xaa45, [4, 1, 4, 2, 1, 4, 4, 4], true, 4, [5 => 'pstr', 6 => 2]],
    ['trap', 0xaa91, [2, 2, 4, 2], true, 4],
    ['trap', 0xa91b, [1, 2, 2, 4], true, 0],
    ['trap', 0xa91d, [1, 2, 2, 4], true, 0],
    ['trap', 0xa878, [2, 2], true, 0],
    ['local', 0x4eb6, [2], false, 0],
    ['local', 0xdb2, [4], false, 0],
    ['local', 0x1cf8, [], false, 0],
    ['jt', 0x1da, [], false, 0],
    ['jt', 0x1d2, [4, 2, 2, 2, 2], false, 2],
    ['jt', 0x1ea, [], false, 4],
    ['trap', 0xa938, [2], true, 0],
    ['trap', 0xa9b4, [], true, 0],
    ['jt', 0xaa, [], false, 0],
    ['trap', 0xa970, [4, 2], true, 2],
    ['trap', 0xa93e, [2], true, 4],
    ['trap', 0xa922, [4], true, 0],
    ['trap', 0xa923, [4], true, 0],
    ['local', 0x38b2, [], false, 0],
    ['local', 0x2d60, [], false, 0],
    ['local', 0x3656, [4], false, 0],
    ['local', 0x3dfc, [4], false, 0],
    ['local', 0x36d8, [4, 4, 4, 4], false, 0],
    ['trap', 0xa852, [], true, 0],
    ['trap', 0xa853, [], true, 0],
    ['local', 0x53ac, [], false, 0],
    ['local', 0x9be, [4, 4], false, 0],
    ['local', 0x552a, [], false, 0],
    ['local', 0xab4, [], false, 0],
    ['addr', 0x17400, [], false, 0],
    ['trap', 0xaa31, [4], true, 0],
    ['trap', 0xa924, [], true, 4],
    ['trap', 0xaa32, [], true, 4],
    ['trap', 0xaa97, [2], true, 0],
    ['local', 0x52f6, [], false, 0],
    ['local', 0xdb2, [4], false, 0],
    ['local', 0x502c, [2, 4, 4, 4], false, 2],
    ['jt', 0x1a2, [4, 4], false, 0],
    ['local', 0x3ce4, [4, 2, 2], false, 0],
    ['trap', 0xa939, [2, 4], true, 0],
    ['trap', 0xa93a, [2, 4], true, 0],
    ['trap', 0xa937, [], true, 0],
    ['trap', 0xa945, [1, 2, 4], true, 0],
    ['jt', 0x15a, [], false, 2],
    ['jt', 0x92, [], false, 2],
    ['local', 0x4fc, [], false, 2],
    ['addr', MISSION_HOOK, [4], false, 0],
    ['trap', 0xa928, [4], true, 0],
    ['local', 0x4c6, [], false, 0],
    ['local', 0x22ac, [], false, 0],
    ['local', 0x9e8, [], false, 0],
    ['local', 0x23ee, [], false, 0],
    ['local', 0x4a96, [], false, 0],
    ['local', 0x2186, [], false, 0],
    ['local', 0xa88, [], false, 0],
    ['local', 0x21fa, [4, 2], false, 2],
    ['local', 0x20f2, [], false, 0],
    ['trap', 0xa91f, [4], true, 0],
    ['trap', 0xa972, [4], true, 0],
    ['trap', 0xa974, [], true, 2],
    ['trap', 0xa999, [2], true, 0],
    ['local', 0x1c92, [], false, 0],
    ['local', 0x54c8, [], false, 0],
    ['local', 0x45a, [], false, 0],
    ['local', 0x4a4, [], false, 0],
    ['local', 0x54fe, [4], false, 0],
    ['jt', 0x10a, [2, 4], false, 2],
    ['jt', 0x16a, [], false, 0],
    ['jt', 0x8a, [], false, 0],
    ['addr', FLIGHT_HOOKS[-0x10b0], [4], false, 0],
    ['addr', FLIGHT_HOOKS[-0x10ac], [4, 4], false, 2],
    ['addr', FLIGHT_HOOKS[-0x10c8], [], false, 4],
    ['addr', FLIGHT_HOOKS[-0x10bc], [4, 4], false, 0],
    ['addr', FLIGHT_HOOKS[-0x10d0], [], false, 0],
    ['addr', FLIGHT_HOOKS[-0x10cc], [], false, 0],
    ['jt', 0x9a, [], false, 2],
    ['jt', 0x132, [], false, 2],
    ['local', 0x34d8, [], false, 0],
    ['addr', READOUTS_HOOK, [], false, 0],
    ['trap', 0xa8cb, [], true, 4],
    ['trap', 0xa8cc, [], true, 0],
    ['trap', 0xa893, [2, 2], true, 0],
    ['trap', 0xa891, [2, 2], true, 0],
    ['trap', 0xa892, [2, 2], true, 0],
    ['trap', 0xa89b, [2, 2], true, 0],
    ['trap', 0xa862, [4], true, 0],
    ['trap', 0xa863, [4], true, 0],
    ['trap', 0xa8c7, [4], true, 0],
    ['trap', 0xa8ca, [4, 4], true, 0],
    ['trap', 0xa8c6, [4], true, 0],
    ['trap', 0xa8a5, [4, 4], true, 0],
    ['trap', 0xa8ce, [2, 2, 4], true, 0],
    ['trap', 0xa8a8, [2, 2, 4], true, 0],
    ['trap', 0xa8cd, [4], true, 0],
    ['trap', 0xa89d, [4], true, 0],
    ['jt', 0x1e2, [2, 2, 2], false, 4],
    ['addr', SESSION_HOOKS[-0x10c4], [], false, 0],
    ['addr', SESSION_HOOKS[-0x10c0], [], false, 0],
    ['addr', SESSION_HOOKS[-0x10b8], [], false, 0],
];

/**
 * The loader's state after relocation: header sizes, image base, entry offset, the block A5 -
 * 0x1082; the image's bss and the block filled with markers (what the routine must clear).
 */
function overlay(int $text, int $data, int $bss, int $block): array
{
    $w = [[(A5 - 0x1048), 4, IMAGE], [(A5 - 0x1064), 4, $text], [(A5 - 0x1060), 4, $data], [(A5 - 0x105c), 4, $bss],
        [(A5 - 0x1054), 4, ENTRY_OFF], [(A5 - 0x1082), 4, BLOCK]];
    foreach (range(0, ($text + $data) - 1) as $k) {
        $w[] = [(IMAGE + $k), 1, 0x11];
    }
    foreach (range(0, ($bss + 4) - 1) as $k) {
        $w[] = [(((IMAGE + $text) + $data) + $k), 1, 0x55];
    }
    foreach (range(0, ($block + 4) - 1) as $k) {
        $w[] = [(BLOCK + $k), 1, 0x66];
    }
    return $w;
}

/**
 * A settings record (words at +0..+0x2a, `fields` over a ramp) and the live options before.
 */
function settings(array $fields, array $live, int $depth, bool $image): array
{
    $hookWrites = [];
    foreach (HOOKS as $k => $v) {
        $hookWrites[] = [(A5 + $k), 4, $v];
    }
    $w = [...[[(A5 - 0x142a), 4, SETTINGS_HANDLE], [SETTINGS_HANDLE, 4, SETTINGS], [(A5 - 0x13f8), 2, $depth],
        [(A5 - 0x1048), 4, ($image ? IMAGE : 0)]], ...$hookWrites];
    foreach (range(0, 0x2c - 1, 2) as $off) {
        $w[] = [(SETTINGS + $off), 2, ($fields[$off] ?? (0x100 + $off))];
    }
    foreach ($live as $off => $v) {
        $w[] = [(A5 + $off), 2, $v];
    }
    return $w;
}

const SAME = [-0x135e => 0x110, -0x1356 => 0x118, -0x1364 => 0x108, -0x135a => 0x114, -0x1358 => 0x116,
    -0x135c => 0x112];

/**
 * SysEnvirons' record as three longs from +0: +6 processor, +9 hasColorQD.
 */
function environs(int $color, int $cpu): array
{
    return ['out', [0x00020001, ((0x0700 << 16) | $cpu), (((0 << 24) | ($color << 16)) | 3)]];
}

function initCases(): array
{
    $i = 'initialize_application';
    $recordFill = [];
    foreach (range(0, 0x30 - 1) as $k) {
        $recordFill[] = [(REC227 + $k), 1, 0x77];
    }
    $base = [...[[(A5 - 0x1548), 4, 0x13000], [H227, 4, REC227], [H228, 4, REC228]], ...$recordFill];
    foreach (array_values(unpack('C*', "\x05Pilot")) as $k => $b) {
        $base[] = [((A5 - 0xc72) + $k), 1, $b];
    }
    foreach (array_values(unpack('C*', "\x03Opt")) as $k => $b) {
        $base[] = [((A5 - 0xc8a) + $k), 1, $b];
    }
    foreach (array_values(unpack('C*', "\x04Logs")) as $k => $b) {
        $base[] = [((A5 - 0xc66) + $k), 1, $b];
    }
    $case = static function (string $name, $color, $cpu, $check, $menu, $r227, $r228, $defaults) use ($base,
        $i): array {
        return ['name' => 'init: '.$name, 'method' => $i, 'args' => [], 'a7' => (STACK_TOP - 4), 'writes' => $base,
            'results' => ['derefs:jt:0x202' => [0 => environs($color, $cpu)], 'jt:0xc2' => [$check],
            'trap:0xa9a0' => [$menu, $r227, $r228], 'jt:0x262' => (!$r227 ? [H227, H228] : [H228]),
            'jt:0x242' => [CTAB], 'trap:0xaa28' => [0xc0ffee], 'local:0x3082' => [$defaults]]];
    };
    return [$case('colour 68020, everything present', 1, 2, 1, 0x19a00, H227, H228, 0),
        $case('no colour, 68040, settings made with defaults', 0, 4, 1, 0x19a00, 0, 0, 0),
        $case('colour 68030, settings made without defaults, 228 present', 1, 3, 1, 0x19a00, 0, H228, 1),
        $case('no MENU 2, system check fails', 0, 1, 0, 0, H227, 0, 0)];
}

function importCases(): array
{
    $m = 'import_settings_from_resource_file';
    $base = [[(A5 - 0x142a), 4, H227], [H227, 4, REC227], [H127, 4, REC127], [(A5 - 0x1042), 2, 0x22]];
    foreach (range(0, 0x30 - 1) as $k) {
        $base[] = [(REC227 + $k), 1, 0x77];
    }
    foreach (range(0, 0x30 - 1) as $k) {
        $base[] = [(REC127 + $k), 1, (0x30 + $k)];
    }
    foreach (array_values(unpack('C*', "\x0eHellcats Prefs")) as $k => $b) {
        $base[] = [((A5 - 0xc94) + $k), 1, $b];
    }
    return [['name' => 'import: no such file', 'method' => $m, 'args' => [], 'writes' => $base,
        'results' => ['trap:0xa997' => [0xffff]]],
        ['name' => 'import: \'HEL1\' 127 and 128', 'method' => $m, 'args' => [], 'writes' => $base,
        'results' => ['trap:0xa997' => [9], 'trap:0xa9a0' => [H127, H128]]],
        ['name' => 'import: no \'HEL1\' 127', 'method' => $m, 'args' => [], 'writes' => $base,
        'results' => ['trap:0xa997' => [9], 'trap:0xa9a0' => [0, H128]]],
        ['name' => 'import: neither', 'method' => $m, 'args' => [], 'writes' => $base,
        'results' => ['trap:0xa997' => [9], 'trap:0xa9a0' => [0, 0]]]];
}

function pilotCases(): array
{
    $m = 'convert_imported_pilots';
    [$table, $imported] = [0x1a000, 0x1a600];
    $base = [[(A5 - 0x1426), 4, H228], [H228, 4, $table], [H128, 4, $imported]];
    foreach (range(0, 20 - 1) as $i) {
        foreach (range(0, 64 - 1) as $k) {
            $base[] = [(($table + ($i * 64)) + $k), 1, ((($i * 7) + ($k * 3)) & 0xff)];
        }
    }
    return [['name' => 'pilots: nothing imported', 'method' => $m, 'args' => [], 'writes' => $base,
        'results' => []], ['name' => 'pilots: 20 records converted', 'method' => $m, 'args' => [],
        'writes' => [...$base, ...[[(A5 - 0xd40), 4, H128]]], 'results' => ['jt:0x272' => [0x500]]]];
}

function prefsCases(): array
{
    $m = 'open_preferences_file';
    $leyteFolderName = [];
    foreach (array_values(unpack('C*', "\x0bLeyte Prefs")) as $k => $b) {
        $leyteFolderName[] = [((A5 - 0xcb6) + $k), 1, $b];
    }
    $base = [...[[(A5 - 0xda0), 4, 0x1b000]], ...$leyteFolderName];
    foreach (array_values(unpack('C*', "\x0bPreferences")) as $k => $b) {
        $base[] = [((A5 - 0xca0) + $k), 1, $b];
    }
    $env = ['out', [0x00020001, 0x07000002, 0x00010003, 0x0000fffe]];
    $wd = ['out', parameterBlock([0x20 => 0xfff0, 0x30 => 0x0000, 0x32 => 0x0010])];
    $cat = ['out', parameterBlock([0x30 => 0x0000, 0x32 => 0x0123])];
    $opened = ['out', parameterBlock([0x16 => 0x8001])];
    $case = static function (string $name, $wdErr, $catErr, $opens, $resErrors) use ($base, $cat, $env, $m, $opened,
        $wd): array {
        return ['name' => 'prefs: '.$name, 'method' => $m, 'args' => [], 'a7' => (STACK_TOP - 4), 'writes' => $base,
            'results' => ['trap:0xa994' => [3, 9], 'derefs:jt:0x2da' => [0 => ['out', 0xffff, 2]],
            'derefs:jt:0x202' => [0 => $env], 'derefs:jt:0x302' => [1 => $wd], 'jt:0x302' => [$wdErr],
            'derefs:jt:0x30a' => [1 => $cat], 'jt:0x30a' => [$catErr], 'derefs:jt:0x2fa' => [1 => $opened],
            'trap:0xa997' => $opens, 'trap:0xa9af' => $resErrors]];
    };
    return [$case('folder found, file present', 0, 0, [7], [0]),
        $case('no folder, file created', 0, 0xffd7, [0xffff, 7], [0]),
        $case('no WD info, creation fails once', 0xffc9, 0, [0xffff, 0xffff, 7], [0xffd8, 0])];
}

/**
 * GDevice i: handle at 0x1C000 + 0x100 i -> record +0x10, its pixmap handle +0x40 -> pixmap +0x50.
 */
function dev($i, $top, $left, $bottom, $right, int $pixel = 8, int $kind = 1, int $flags = 1): array
{
    $h = (0x1c000 + (0x100 * $i));
    [$rec, $ph, $pm] = [($h + 0x10), ($h + 0x40), ($h + 0x50)];
    $w = [[$h, 4, $rec], [($rec + 4), 2, $kind], [($rec + 0x14), 1, $flags], [($rec + 0x16), 4, $ph], [$ph, 4, $pm],
        [$pm, 4, (0x40000000 + (0x100000 * $i))], [($pm + 4), 2, (0x8280 + $i)], [($pm + 6), 2, $top],
        [($pm + 8), 2, $left], [($pm + 0xa), 2, $bottom], [($pm + 0xc), 2, $right], [($pm + 0x20), 2, $pixel]];
    return [$h, $w];
}

/**
 * An EventRecord (what, message, when, where, modifiers: 16 bytes) as the four longs "out" writes.
 */
function eventRecord(int $what, int $message = 0, int $when = 0x1234, int $where = 0x00500060,
    int $modifiers = 0): array
{
    return [((($what & 0xffff) << 16) | ($message >> 16)), ((($message & 0xffff) << 16) | ($when >> 16)),
        ((($when & 0xffff) << 16) | ($where >> 16)), ((($where & 0xffff) << 16) | ($modifiers & 0xffff))];
}

function redrawCases(): array
{
    $m = 'redraw_main_window';
    $case = static function (string $name, int $up = 1, bool $image = true, int $running = 1, int $drawn = 0,
        int $two = 0, int $multi = 0, array $sides = [], int $offscreen = 0) use ($m): array {
        $w = [[(A5 - 0x1544), 2, $up], [(A5 - 0x1048), 4, ($image ? IMAGE : 0)], [(A5 - 0x1376), 2, $running],
            [(A5 - 0x1368), 2, $drawn], [(A5 - 0x1352), 2, $two], [(A5 - 0x1074), 2, $multi],
            [(A5 - 0x10e0), 4, 0x17400], [(A5 - 0x107c), 4, $offscreen]];
        foreach ([...[-0x13d6], ...$sides] as $k => $off) {
            array_push($w, [(A5 + $off), 4, (0x1c000 + (0x100 * $k))], [((A5 + $off) + 0xe), 2, (0x280 + $k)],
                [((A5 + $off) + 0x10), 2, 1], [((A5 + $off) + 0x12), 4, (0x40000000 + (0x100000 * $k))]);
        }
        return ['name' => 'redraw: '.$name, 'method' => $m, 'args' => [], 'a7' => (STACK_TOP - 4), 'writes' => $w,
            'results' => []];
    };
    return [$case('window not up', up: 0), $case('no overlay image', image: false),
        $case('one screen, first drawing'), $case('one screen, already drawn', drawn: 1),
        $case('two screens, left and right, offscreen port', two: 1, multi: 1, sides: [-0x13c0, -0x13aa],
        offscreen: 0x1dc00), $case('two-screen option without the devices', two: 1, multi: 0)];
}

function pollCases(): array
{
    $m = 'poll_and_dispatch_event';
    $window = 0x1e000;
    $base = [[(A5 - 0x1548), 4, $window], [(A5 - 0x1544), 2, 1]];
    $case = static function (string $name, $record, int $got = 1) use ($base, $m): array {
        $res = ['trap:0xa970' => [($got ? 0x100 : 0)], 'trap:0xa93e' => [0x00810003]];
        if (($record !== null)) {
            $res['derefs:trap:0xa970'] = [0 => ['out', $record]];
        }
        return ['name' => 'poll: '.$name, 'method' => $m, 'args' => [], 'a7' => (STACK_TOP - 4), 'writes' => $base,
            'results' => $res];
    };
    return [$case('no event', eventRecord(0), got: 0), $case('mouse-down', eventRecord(1, 0, where: 0x00400030)),
        $case('command key', eventRecord(3, 113, modifiers: 0x0100)),
        $case('key without the command bit', eventRecord(3, 113)),
        $case('update of the game window', eventRecord(6, $window)),
        $case('update of another window', eventRecord(6, 0x1e800)),
        $case('activate', eventRecord(8, $window, modifiers: 1))];
}

function layoutCases(): array
{
    $m = 'layout_game_window_and_view';
    $window = 0x1e000;
    $case = static function (string $name, $rect, int $depth = 8, int $option = 1, int $two = 0, int $multi = 0,
        int $width = 640, int $height = 480, bool $win = false, int $visible = 0, int $offscreen = 0,
        bool $hook = false, int $skip = 0, array $sides = [], ?array $results = null) use ($m, $window): array {
        $w = [[0xbaa, 2, 20], [(A5 - 0x142a), 4, H227], [H227, 4, REC227], [(REC227 + 0xe), 2, $option],
            [(REC227 + 0x1c), 2, $two], [(A5 - 0x1074), 2, $multi], [(A5 - 0x13fc), 2, $width],
            [(A5 - 0x13fa), 2, $height], [(A5 - 0x13f8), 2, $depth], [(A5 - 0x106a), 2, $skip],
            [(A5 - 0x107c), 4, $offscreen], [(A5 - 0x1070), 2, ($hook ? 1 : 0)],
            [(A5 - 0x10e4), 4, ($hook ? HOOKS[-0x10e4] : 0)], [(A5 - 0x1548), 4, ($win ? $window : 0)],
            [($window + 0x6e), 1, $visible], [(A5 - 0x13c4), 4, 0x1d800], [(A5 - 0x13c8), 2, 0x50]];
        foreach (array_values(unpack('C*', "\x0aLeyte Gulf")) as $k => $b) {
            $w[] = [((A5 - 0xcb8) + $k), 1, $b];
        }
        foreach ([...[-0x13d6], ...$sides] as $k => $recOff) {
            array_push($w, [(A5 + $recOff), 4, (0x1c000 + (0x100 * $k))],
                [((A5 + $recOff) + 0xa), 4, (0x40000000 + (0x100000 * $k))],
                [((A5 + $recOff) + 0xe), 2,
                (($depth < 8) ? (0x280 >> ((3 - strlen(decbin(min($depth, 8)))) + 1)) : 0x280)]);
        }
        $res = ['trap:0xaa45' => [$window], 'trap:0xaa91' => [0x1d900, 0x1da00], 'jt:0x1d2' => [1],
            'jt:0x1ea' => [0x1db00]];
        $res = array_replace($res, ($results ?: []));
        // C words, pushed right to left (MPW C): the stack holds them above the return address.
        $frame = [];
        foreach ($rect as $v) {
            $frame[] = [2, ($v & 0xffff)];
        }
        return ['name' => 'layout: '.$name, 'method' => $m, 'args' => $rect, 'stack' => $frame,
            'a7' => ((STACK_TOP - (2 * count($rect))) - 4), 'writes' => $w, 'results' => $res];
    };
    return [$case('first window, 8 bits', [20, 0, 480, 640]),
        $case('visible window, 4 bits, half width, offscreen port, resize hook', [20, 0, 480, 640], depth: 4,
        option: 2, win: true, visible: 1, offscreen: 0x1dc00, hook: true),
        $case('1 bit, the buffer fails', [20, 0, 342, 512], depth: 1, width: 512, height: 342,
        results: ['jt:0x1d2' => [0]]),
        $case('two screens, left and right', [20, 0, 480, 640], two: 1, multi: 1, sides: [-0x13c0, -0x13aa]),
        $case('512 x 342, the menu bar skipped', [20, 0, 342, 512], width: 512, height: 322),
        $case('menu bar already skipped, shrink to fit', [0, 0, 300, 640], skip: 1, width: 640, height: 480)];
}

function configureCases(): array
{
    $m = 'configure_display_from_main_device';
    $window = 0x1e000;
    $base = [[0xbaa, 2, 20], [(A5 - 0x142a), 4, H227], [H227, 4, REC227], [(REC227 + 0x1c), 2, 0x0102],
        [(A5 - 0x1548), 4, $window], [($window + 0x6e), 1, 1], [(A5 - 0x1376), 2, 1], [(A5 - 0xdb4), 4, 0x1b100]];
    $case = static function (string $name, $devs, $mains, $nexts, int $mmu = 0) use ($base, $m): array {
        $writes = $base;
        $hs = [];
        foreach ($devs as $i => $d) {
            [$h, $w] = dev($i, ...$d);
            $hs[] = $h;
            array_push($writes, ...$w);
        }
        $mainDevices = [];
        foreach ($mains as $k) {
            $mainDevices[] = $hs[$k];
        }
        $nextDevices = [];
        foreach ($nexts as $k) {
            $nextDevices[] = (($k !== null) ? $hs[$k] : 0);
        }
        return ['name' => 'configure: '.$name, 'method' => $m, 'args' => [], 'writes' => $writes,
            'results' => ['trap:0xaa2a' => $mainDevices, 'trap:0xaa29' => [$hs[0]], 'trap:0xaa2b' => $nextDevices,
            'jt:0x31a' => [($mmu << 8)], 'jt:0x242' => [0x1d000, 0x1d200, 0x1d400, 0x1d600]]];
    };
    return [$case('8 bits, one screen', [[0, 0, 480, 640]], [0], [null]),
        $case('16 bits, then 8 after the rescan', [[0, 0, 480, 640, 16], [0, 0, 480, 640]], [0, 1],
        [1, null, 1, null]), $case('2 bits stays unsupported', [[0, 0, 480, 640, 2]], [0, 0], [null]),
        $case('two screens, MMU32Bit set', [[0, 0, 480, 640], [0, 640, 480, 1280]], [0], [1, null], mmu: 1)];
}

function scanCases(): array
{
    $m = 'scan_display_devices';
    $case = static function (string $name, $devs, $mainIndex, int $mmu = 0, array $maps = []) use ($m): array {
        [$hs, $writes] = [[], [[((A5 - 0x13d6) + 4), 4, 0], [(A5 - 0x1074), 2, 0x55]]];
        foreach ($devs as $i => $d) {
            [$h, $w] = dev($i, ...$d);
            $hs[] = $h;
            array_push($writes, ...$w);
        }
        foreach ($maps as [$off, $at]) {
            $writes[] = [((A5 + $off) + 4), 4, $at];
        }
        return ['name' => 'scan: '.$name, 'method' => $m, 'args' => [], 'writes' => $writes,
            'results' => ['trap:0xaa2a' => [$hs[$mainIndex]], 'trap:0xaa29' => [$hs[0]],
            'trap:0xaa2b' => [...array_slice($hs, 1), ...[0]], 'jt:0x31a' => [($mmu << 8)],
            'jt:0x242' => [0x1d000, 0x1d200, 0x1d400]]];
    };
    $main = [0, 0, 480, 640];
    return [$case('one screen', [$main], 0),
        $case('main, left and right', [$main, [0, -640, 480, 0], [0, 640, 480, 1280]], 0),
        $case('sides that do not match', [$main, [0, -640, 480, 0, 4], [0, 640, 400, 1280]], 0),
        $case('main second, MMU32Bit set', [[0, -640, 480, 0, 8, 0, 0], $main], 1, mmu: 1),
        $case('index maps already there', [$main, [0, 640, 480, 1280]], 0,
        maps: [[-0x13d6, 0x1d800], [-0x13aa, 0x1da00]])];
}

const PM_PORT = 0x1c000;
const MAP1 = 0x1c100;
const MAP2 = 0x1c400;
const REVERSE = 0x1c800;

/**
 * build_palette_index_map and rebuild_all_palette_index_maps over synthetic device records
 * (A5 - 0x13ec + 0x16 * i): PMForeColor is a stand-in, so the port's colour word (A5 - 0x168a +0x52)
 * stays as written and every index after the first hits it again, which exercises the duplicate
 * flag's condition (A5 - 0x1352 and A5 - 0x1074, or device 1).
 */
function paletteMapCases(): array
{
    $world = static function ($depth, $colour, array $devices = [1], int $w1352 = 0, int $w1074 = 0,
        int $offscreen = 0, int $flag = 0x7777, int $mode = 8): array {
        $w = [[(A5 - 0x2cc), 2, $depth], [(A5 - 0x168a), 4, PM_PORT], [(PM_PORT + 0x52), 2, ($colour & 0xffff)],
            [(A5 - 0x1352), 2, $w1352], [(A5 - 0x1074), 2, $w1074], [(A5 - 0x1548), 4, 0x1d000],
            [(A5 - 0x106c), 2, $flag], [(A5 - 0x107c), 4, $offscreen], [(A5 - 0x13f8), 2, $mode],
            [(A5 - 0x1168), 4, 0xdeadbeef]];
        foreach ($devices as $i) {
            $rec = ((A5 - 0x13ec) + (0x16 * $i));
            array_push($w, [$rec, 4, (0x1e000 + (0x10 * $i))], [($rec + 4), 4, (($i === 1) ? MAP1 : MAP2)]);
        }
        foreach (range(0, 0x100 - 1) as $k) {
            $w[] = [(REVERSE + (2 * $k)), 2, 0x5a5a];
        }
        return $w;
    };
    [$b, $r] = ['build_palette_index_map', 'rebuild_all_palette_index_maps'];
    $gd = ['trap:0xa924' => [0x1d000, 0x1d000, 0x1d000], 'trap:0xaa32' => [0x1f000, 0x1f000, 0x1f000]];
    $bcase = static function (string $name, $device, $writes, ?array $results = null) use ($b, $gd): array {
        $args = [$device, (REVERSE - 4), (($device === 1) ? MAP1 : MAP2), REVERSE];
        return ['name' => 'palette map: '.$name, 'method' => $b, 'args' => $args,
            'stack' => [[2, $args[0]], [4, $args[1]], [4, $args[2]], [4, $args[3]]], 'a7' => ((STACK_TOP - 14) - 4),
            'writes' => $writes, 'results' => ($results ?: $gd)];
    };
    $rcase = static function (string $name, $writes, ?array $results = null) use ($gd, $r): array {
        return ['name' => 'rebuild maps: '.$name, 'method' => $r, 'args' => [], 'a7' => (STACK_TOP - 4),
            'writes' => $writes, 'results' => ($results ?: $gd)];
    };
    return [$bcase('no device', 2, $world(8, 5)), $bcase('depth 4', 1, $world(4, 3)),
        $bcase('depth 8, device 1 (flag set)', 1, $world(8, 7)),
        $bcase('depth 8, device 2, flags clear (no flag)', 2, $world(8, 7, devices: [2])),
        $bcase('depth 8, device 2, both flags (flag set)', 2, $world(8, 7, devices: [2], w1352: 1, w1074: 1)),
        $bcase('depth 8, device 3, one flag only', 3, $world(8, 9, devices: [3], w1352: 1)),
        $bcase('depth 8, front window other', 1, $world(8, 2),
        ['trap:0xa924' => [0x1d100], 'trap:0xaa32' => [0x1f000]]),
        $rcase('depth 1: standard colours', $world(8, 1, mode: 1)), $rcase('no palette depth', $world(0, 1)),
        $rcase('devices 1 and 3, offscreen port', $world(8, 4, devices: [1, 3], offscreen: 0x1d800)),
        $rcase('depth 4, device 2', $world(4, 6, devices: [2]))];
}

/**
 * check_device_color_state_changed: the fresh maps are all one colour (PMForeColor a stand-in, the
 * port's +0x52 as written), so a record map of that colour is unchanged and one with another entry
 * changed. refresh_display_if_changed over a synthetic main device chain.
 */
function colourCheckCases(): array
{
    $world = static function ($colour, $maps, int $depth = 8, int $mode = 8, bool $image = true,
        bool $hook = true): array {
        $w = [[(A5 - 0x2cc), 2, $depth], [(A5 - 0x168a), 4, PM_PORT], [(PM_PORT + 0x52), 2, $colour],
            [(A5 - 0x1352), 2, 0], [(A5 - 0x1074), 2, 0], [(A5 - 0x1548), 4, 0x1d000], [(A5 - 0x106c), 2, 0x7777],
            [(A5 - 0x13f8), 2, $mode], [(A5 - 0x13d2), 4, 0x1e010], [(A5 - 0x1048), 4, ($image ? IMAGE : 0)],
            [(A5 - 0x10d8), 4, ($hook ? HOOKS[-0x10d8] : 0)]];
        foreach ($maps as $i => $entries) {
            [$rec, $at] = [((A5 - 0x13ec) + (0x16 * $i)), (($i === 1) ? MAP1 : MAP2)];
            $colourWrites = [];
            foreach (range(0, 0xd9 - 1) as $k) {
                $colourWrites[] = [($at + (2 * $k)), 2, ($entries[$k] ?? $colour)];
            }
            array_push($w, ...[...[[$rec, 4, (0x1e000 + (0x10 * $i))], [($rec + 4), 4, $at]], ...$colourWrites]);
        }
        return $w;
    };
    $gd = ['trap:0xa924' => array_fill(0, 4, 0x1d000), 'trap:0xaa32' => array_fill(0, 4, 0x1f000)];
    $c = 'check_device_color_state_changed';
    $ccase = static function (string $name, $writes) use ($c, $gd): array {
        return ['name' => 'colour check: '.$name, 'method' => $c, 'args' => [], 'a7' => (STACK_TOP - 4),
            'writes' => $writes, 'results' => $gd];
    };
    [$GDH, $GD, $PMH, $PM] = [0x1d200, 0x1d210, 0x1d300, 0x1d310];
    $refresh = static function (string $name, ?int $main = null, int $pixel = 8, int $mode = 8, int $flag = 1,
        bool $image = true, int $live = 1) use ($GD, $GDH, $PM, $PMH): array {
        $main ??= $GDH;
        $w = [[(A5 - 0x1078), 4, $GDH], [$GDH, 4, $GD], [($GD + 0x16), 4, $PMH], [$PMH, 4, $PM],
            [($PM + 0x20), 2, $pixel], [(A5 - 0x13f8), 2, $mode], [(A5 - 0x1070), 2, $flag],
            [(A5 - 0x1048), 4, ($image ? IMAGE : 0)], [(A5 - 0x1544), 2, $live],
            [(A5 - 0x10d8), 4, HOOKS[-0x10d8]]];
        return ['name' => 'refresh: '.$name, 'method' => 'refresh_display_if_changed', 'args' => [],
            'a7' => (STACK_TOP - 4), 'writes' => $w, 'results' => ['trap:0xaa2a' => [$main]]];
    };
    return [$ccase('depth 1', $world(5, [1 => []], mode: 1)), $ccase('unchanged', $world(5, [1 => []])),
        $ccase('device 1 changed', $world(5, [1 => [7 => 9]])),
        $ccase('device 2 changed, no image', $world(5, [2 => [0 => 1]], image: false)),
        $ccase('devices 1 and 3, 3 changed', $world(5, [1 => [], 3 => [0xd8 => 2]])), $refresh('nothing changed'),
        $refresh('another main device', main: 0x1d400), $refresh('depth changed, hook', pixel: 4),
        $refresh('depth changed, no flag', pixel: 4, flag: 0),
        $refresh('depth changed, no image', pixel: 4, image: false),
        $refresh('depth changed, not live', pixel: 4, live: 0)];
}

/**
 * update_menu_items over synthetic menus and a settings record (**(A5 - 0x142a)) whose bytes and
 * words are a ramp with the chosen fields; the front window (a desk accessory when its kind is
 * negative) from FrontWindow.
 */
function menuCases(): array
{
    [$SH, $SR, $WIN] = [0x1d500, 0x1d510, 0x1d600];
    $case = static function (string $name, ?int $front = null, int $kind = 8, int $playing = 1, int $state = 3,
        bool $image = true, int $w136e = 0, int $w1542 = 0, int $w132e = 0, int $w1074 = 1, int $w1352 = 0,
        int $sound = 1, int $depth = 8, int $shown = 0, ?array $fields = null) use ($SH, $SR, $WIN): array {
        $front ??= $WIN;
        $w = [[(A5 - 0x142a), 4, $SH], [$SH, 4, $SR], [($WIN + 0x6c), 2, ($kind & 0xffff)],
            [(A5 - 0x1070), 2, $playing], [(A5 - 0x1376), 2, ($state & 0xffff)],
            [(A5 - 0x1048), 4, ($image ? IMAGE : 0)], [(A5 - 0x136e), 2, $w136e], [(A5 - 0x1542), 2, $w1542],
            [(A5 - 0x132e), 2, $w132e], [(A5 - 0x1074), 2, $w1074], [(A5 - 0x1352), 2, $w1352],
            [(A5 - 0x1071), 1, $sound], [(A5 - 0x13f8), 2, $depth], [(A5 - 0xc3a), 2, $shown],
            [(A5 - 0xc4a), 4, 0x1d700], [(A5 - 0xc46), 4, 0x1d710], [(A5 - 0xc42), 4, 0x1d720],
            [(A5 - 0xc3e), 4, 0x1d730]];
        foreach (range(0, 0x20 - 1) as $k) {
            $w[] = [($SR + $k), 1, ((($k * 7) + 1) & 1)];
        }
        foreach (($fields ?: [0xe => 2, 0x10 => 4]) as $off => $v) {
            $w[] = [($SR + $off), 2, $v];
        }
        return ['name' => 'menus: '.$name, 'method' => 'update_menu_items', 'args' => [], 'a7' => (STACK_TOP - 4),
            'writes' => $w, 'results' => ['trap:0xa924' => [$front]]];
    };
    return [$case('playing, state 3'), $case('no front window', front: 0),
        $case('desk accessory in front, shown before', kind: -2, shown: 0),
        $case('desk accessory, already shown', kind: -2, shown: 1),
        $case('not playing, state 0, depth 4', playing: 0, state: 0, depth: 4),
        $case('state 0 with an image', state: 0),
        $case('state 1, 0x136e and 0x1542 set', state: 1, w136e: 1, w1542: 1, w132e: 1),
        $case('no image, busy, depth 1', image: false, w1352: 1, depth: 1, fields: [0xe => 3, 0x10 => 1]),
        $case('state -1, 0x1074 clear', state: -1, w1074: 0, sound: 0, fields: [0xe => 1, 0x10 => 5])];
}

/**
 * start_new_mission: the two checks (JT $15a, $92) and the session (0x4fc) as stand-ins with chosen
 * results, the counters and flags as markers to be cleared.
 */
function missionCases(): array
{
    $WIN = 0x1d800;
    $case = static function (string $name, $ready, $check, $session, int $up = 1, int $playing = 1,
        bool $image = true, int $depth = 1, int $state = 0xfffe) use ($WIN): array {
        $w = [[(A5 - 0x10dc), 4, MISSION_HOOK], [(A5 - 0x10d8), 4, HOOKS[-0x10d8]], [(A5 - 0x1376), 2, $state],
            [(A5 - 0x1544), 2, $up], [(A5 - 0x1548), 4, $WIN], [(A5 - 0x168a), 4, 0x1d900],
            [(A5 - 0x1070), 2, $playing], [(A5 - 0x1048), 4, ($image ? IMAGE : 0)], [(A5 - 0x13f8), 2, $depth]];
        foreach ([-0x136e, -0x132e, -0x1330, -0x132c, -0x1542, -0x1540, -0x153e] as $off) {
            $w[] = [(A5 + $off), 2, 0x1111];
        }
        foreach (range(0, 0xc - 1) as $i) {
            $w[] = [((A5 - 0x1420) + (2 * $i)), 2, (0x2200 + $i)];
        }
        foreach (range(0, 0xc - 1) as $i) {
            $w[] = [((A5 - 0x1348) + (2 * $i)), 2, (0x3300 + $i)];
        }
        return ['name' => 'mission: '.$name, 'method' => 'start_new_mission', 'args' => [], 'a7' => (STACK_TOP - 4),
            'writes' => $w, 'results' => ['jt:0x15a' => $ready, 'jt:0x92' => $check, 'local:0x4fc' => $session]];
    };
    return [$case('not ready', [0], [1], [0]), $case('check refuses', [1], [0], [0]),
        $case('one mission, window up, 1-bit hook', [1], [1], [0]),
        $case('one mission, window down', [1], [1], [0], up: 0),
        $case('depth 8: no 1-bit hook', [1], [1], [0], depth: 8),
        $case('two missions, then not ready', [1, 1, 0], [1, 1], [1, 0]),
        $case('session again, then the check refuses', [1, 1], [1, 0], [1], playing: 0)];
}

/**
 * begin_overlay_session (FreeMem below / above 100 000 bytes: MaxMem or not) and
 * end_overlay_session (sound on / off, the menu bar hidden or not); every callee a stand-in.
 */
function sessionCases(): array
{
    $hooks = [];
    foreach (SESSION_HOOKS as $k => $v) {
        $hooks[] = [(A5 + $k), 4, $v];
    }
    $out = [];
    foreach ([50000, 0x186a0, 0x7fffffff] as $free) {
        $out[] = ['name' => sprintf('begin session: FreeMem %d', $free), 'method' => 'begin_overlay_session',
            'args' => [], 'a7' => (STACK_TOP - 4), 'writes' => $hooks, 'results' => ['jt:0x222' => [$free]]];
    }
    foreach ([0, 1] as $sound) {
        foreach ([0, 1] as $hidden) {
            $out[] = ['name' => sprintf('end session: sound %d, bar hidden %d', $sound, $hidden),
                'method' => 'end_overlay_session', 'args' => [], 'a7' => (STACK_TOP - 4), 'results' => [],
                'writes' => [...$hooks, ...[[(A5 - 0x136c), 2, $sound], [(A5 - 0x106a), 2, $hidden]]]];
        }
    }
    return $out;
}

/**
 * load_game_sounds: the loader (0x21fa) answers each load from the case (0 loaded, nonzero not),
 * FreeMem above or below 0x2e400 picks the engine sound; slot 8's fallback when its first is missing.
 */
function soundCases(): array
{
    $m = 'load_game_sounds';
    $case = static function (string $name, $free, $loads) use ($m): array {
        return ['name' => 'sounds: '.$name, 'method' => $m, 'args' => [], 'a7' => (STACK_TOP - 4),
            'writes' => [[(A5 - 0x1170), 4, 0]], 'results' => ['jt:0x222' => [$free], 'local:0x21fa' => $loads]];
    };
    return [$case('all loaded, plenty free', 0x40000, [0]), $case('all loaded, little free', 0x2e400, [0]),
        $case('one missing', 0x40000, [...[0, 0, 0, 1], ...array_fill(0, 10, 0)]),
        $case('slot 8 missing, its fallback loads', 0x10000, [...array_fill(0, 12, 0), ...[1, 0]]),
        $case('slot 8 and its fallback missing', 0x10000, [...array_fill(0, 12, 0), ...[1, 1]])];
}

/**
 * restore_screen_globals; process_pending_update_events over a sequence of update events
 * (GetNextEvent answering true for each, then false; the records written into the frame) for the game
 * window A5 - 0x1548 or another; handle_update_event with the window up or down, for it or another.
 */
function updateCases(): array
{
    [$win, $other] = [0x1d800, 0x1dc00];
    $base = [[(A5 - 0x1548), 4, $win], [(A5 - 0x1544), 2, 1]];
    $out = [['name' => 'screen globals restored', 'method' => 'restore_screen_globals', 'args' => [],
        'results' => [], 'writes' => [[(A5 - 0x1078), 4, 0x1e200], [(A5 - 0x13c4), 4, 0x12345678],
        [(A5 - 0x13c8), 2, 0x2a0], [(A5 - 0x13c6), 2, 1], [(A5 - 0x1400), 4, 0], [(A5 - 0x13f6), 2, 0],
        [(A5 - 0x1390), 2, 0]]]];
    foreach ([['none', []], ['one for the game window', [$win]], ['one for another window', [$other]],
        ['two for the game window, then another', [$win, $win, $other]]] as [$name, $windows]) {
        $updateEvents = [];
        foreach ($windows as $w) {
            $updateEvents[] = eventRecord(6, $w);
        }
        $records = ($updateEvents ?: [eventRecord(0)]);
        $out[] = ['name' => 'pending updates: '.$name, 'method' => 'process_pending_update_events', 'args' => [],
            'a7' => (STACK_TOP - 4), 'writes' => $base,
            'results' => ['trap:0xa970' => [...array_fill(0, count($windows), 0x100), ...[0]],
            'derefs:trap:0xa970' => [0 => ['outseq', $records]]]];
    }
    $EV = 0x1d400;
    foreach ([['game window', 1, $win], ['window down', 0, $win], ['another window', 1, $other]] as [$name, $up,
        $w]) {
        $out[] = ['name' => 'update event: '.$name, 'method' => 'handle_update_event', 'args' => [$EV],
            'stack' => [[4, $EV]], 'a7' => ((STACK_TOP - 4) - 4), 'results' => [],
            'writes' => [[(A5 - 0x1548), 4, $win], [(A5 - 0x1544), 2, $up], [$EV, 2, 6], [($EV + 2), 4, $w]]];
    }
    return $out;
}

/**
 * run_flight_session_leyte (0x4fc) over whole sessions: every callee a stand-in. Each frame calls
 * GetNextEvent once for the keys, then for the other events until it answers false; `frames` gives,
 * per frame, the key event (or None) and the other events. TickCount climbs by 4 a call, so each
 * frame's four-tick wait passes at once; the key hook (A5 - 0x10ac) answers from `hooks`.
 */
function flightCases(): array
{
    [$ROSTERH, $RECORDS] = [0x1d000, 0x1d100];
    $devices = (A5 - 0x13d6);
    $case = static function (string $name, $frames, $hooks, array $conclude = [1], int $up = 1, bool $two = false,
        int $status = 0, int $ask = 0) use ($RECORDS, $ROSTERH, $devices): array {
        [$calls, $records] = [[], []];
        foreach ($frames as [$key, $others]) {
            $calls[] = ($key ? 0x100 : 0);
            $records[] = ($key ?: eventRecord(0));
            foreach ($others as $e) {
                $calls[] = 0x100;
                $records[] = $e;
            }
            $calls[] = 0;
            $records[] = eventRecord(0);
        }
        $w = [];
        foreach (FLIGHT_HOOKS as $k => $v) {
            $w[] = [(A5 + $k), 4, $v];
        }
        array_push($w, [(A5 - 0x1426), 4, $ROSTERH], [$ROSTERH, 4, $RECORDS], [(A5 - 0x1422), 2, 1],
            [(($RECORDS + 0x40) + 0x22), 2, 3], [(($RECORDS + 0x40) + 0x20), 2, 0], [(A5 - 0x132e), 2, $status],
            [(A5 - 0x1544), 2, $up], [(A5 - 0x1548), 4, 0x1d800], [(A5 - 0x1352), 2, ($two ? 1 : 0)],
            [(A5 - 0x1074), 2, ($two ? 1 : 0)], [(A5 - 0x1072), 2, $ask], [(A5 - 0x1086), 4, 0],
            [(A5 - 0x13f0), 2, 640], [(A5 - 0x13ee), 2, 480], [(A5 - 0x1576), 4, 0x00100020], [0xbaa, 2, 20],
            [(A5 - 0x107e), 2, 0], [(A5 - 0x1368), 2, 1], [(A5 - 0x142a), 4, SETTINGS_HANDLE],
            [SETTINGS_HANDLE, 4, SETTINGS], [(SETTINGS + 0x10), 2, 2], [(A5 - 0x1071), 1, 0],
            [(A5 - 0xe24), 4, 0x1d900]);
        if ($two) {
            array_push($w, [$devices, 4, 0x1e000], [($devices + 0x12), 4, 0x500000], [($devices + 0xe), 2, 0x280],
                [($devices + 0x10), 2, 1], [($devices + 0x16), 4, 0], [($devices + 0x2c), 4, 0x1e100],
                [(($devices + 0x2c) + 0x12), 4, 0x600000]);
        }
        $tickCounts = [];
        foreach (range(1, 600 - 1) as $k) {
            $tickCounts[] = (4 * $k);
        }
        return ['name' => 'flight: '.$name, 'method' => 'run_flight_session_leyte', 'args' => [],
            'a7' => (STACK_TOP - 4), 'writes' => $w,
            'results' => ['trap:0xa970' => $calls, 'derefs:trap:0xa970' => [0 => ['outseq', $records]],
            'trap:0xa975' => $tickCounts, sprintf('addr:0x%x', FLIGHT_HOOKS[-0x10ac]) => $hooks,
            'jt:0x10a' => $conclude, sprintf('addr:0x%x', FLIGHT_HOOKS[-0x10c8]) => [$ask]]];
    };
    $CMD = 0x100;
    $key = static function ($c, int $what = 4, ?int $mods = null) use ($CMD): array {
        $mods ??= $CMD;
        return eventRecord($what, $c, modifiers: $mods);
    };
    return [$case('command-Q quits', [[$key(0x51), []]], [0]),
        $case('hook 2: next mission, then 5', [[null, []], [null, []], [null, []]], [0, 2, 5]),
        $case('concluded, answer 1', [[null, []]], [1], conclude: [1]),
        $case('concluded, answer 3: again, then quit', [[null, []], [null, []]], [1, 5], conclude: [3]),
        $case('plain key, two devices: paused, then quit', [[$key(0x61, 3, 0), []], [null, []]], [4, 5], two: true),
        $case('an update mid-flight, then quit', [[null, [eventRecord(6, 0x1d800)]], [null, []]], [0, 5]),
        $case('first show, T and 3 keys, status written', [[$key(0x54), []], [$key(0x33), []], [$key(0x71), []]],
        [0, 0, 0], up: 0, status: 2),
        $case('the ask hook, an activate, then quit', [[null, [eventRecord(8, 0x1d800, modifiers: 1)]], [null, []]],
        [0, 0, 5], ask: 1)];
}

/**
 * save_changed_settings (changed or not); quit_application after 1.0.3's cases (the confirm JT $9a
 * answering 0 or 2; with changed settings the ask JT $132 answering 1 save, 2 cancel, 3 go on; the
 * window shown or not; ExitToShell a stand-in that returns); redraw_panel_readouts_locked with both,
 * one or neither session handle.
 */
function quitCases(): array
{
    $out = [];
    foreach ([0, 1] as $changed) {
        $out[] = ['name' => sprintf('save settings: changed %d', $changed), 'method' => 'save_changed_settings',
            'args' => [], 'results' => [],
            'writes' => [[(A5 - 0x1408), 2, $changed], [(A5 - 0x142a), 4, SETTINGS_HANDLE]]];
    }
    foreach ([[0, 1, 1, 1], [2, 0, 0, 1], [2, 1, 1, 1], [2, 1, 2, 1], [2, 1, 3, 0]] as [$confirm, $changed, $answer,
        $shown]) {
        $out[] = ['name' => sprintf('quit: confirm %d changed %d answer %d shown %d', $confirm, $changed, $answer,
            $shown), 'method' => 'quit_application', 'args' => [], 'a7' => (STACK_TOP - 4),
            'writes' => [[(A5 - 0x1408), 2, $changed], [(A5 - 0x1544), 2, $shown], [(A5 - 0x1548), 4, 0x1d800],
            [(A5 - 0x142a), 4, SETTINGS_HANDLE]], 'results' => ['jt:0x9a' => [$confirm], 'jt:0x132' => [$answer]]];
    }
    foreach ([[1, 1], [1, 0], [0, 1]] as [$first, $second]) {
        $out[] = ['name' => sprintf('panel readouts: handles %d %d', $first, $second),
            'method' => 'redraw_panel_readouts_locked', 'args' => [], 'a7' => (STACK_TOP - 4), 'results' => [],
            'writes' => [[(A5 - 0x1270), 4, ($first ? 0x1d300 : 0)], [(A5 - 0x1256), 4, ($second ? 0x1d310 : 0)],
            [(A5 - 0x10b4), 4, READOUTS_HOOK]]];
    }
    return $out;
}

function build(): array
{
    [$a, $d] = ['apply_settings_to_live_options', 'apply_display_palettes'];
    $serviceTableCases = [];
    foreach ([0x400000, 0x1c2000, 0x1c2001, 0x80000] as $free) {
        $serviceTableCases[] = ['name' => sprintf('service table, FreeMem 0x%x', $free),
            'method' => 'install_overlay_service_table', 'args' => [], 'writes' => [],
            'results' => ['jt:0x222' => [$free], 'jt:0x242' => [0x1a000]]];
    }
    return [['name' => 'settings: nothing changed, depth 8', 'method' => $a, 'args' => [],
        'writes' => settings([], SAME, 8, true), 'results' => []],
        ['name' => 'settings: the view fields changed', 'method' => $a, 'args' => [],
        'writes' => settings([0x10 => 7], SAME, 8, true), 'results' => []],
        ['name' => 'settings: +0x16 changed', 'method' => $a, 'args' => [],
        'writes' => settings([0x16 => 3], SAME, 8, true), 'results' => []],
        ['name' => 'settings: +0x12 changed at depth 8', 'method' => $a, 'args' => [],
        'writes' => settings([0x12 => 9], SAME, 8, true), 'results' => []],
        ['name' => 'settings: depth 4 clears the depth-8 options', 'method' => $a, 'args' => [],
        'writes' => settings([0x12 => 9], SAME, 4, true), 'results' => []],
        ['name' => 'settings: everything changed, no overlay image', 'method' => $a, 'args' => [],
        'writes' => settings([0x10 => 1, 0x16 => 2, 0x12 => 3], SAME, 8, false), 'results' => []],
        ['name' => 'settings: all changed with an image', 'method' => $a, 'args' => [],
        'writes' => settings([0x10 => 1, 0x18 => 5, 0x16 => 2, 0x12 => 3, 0x28 => 0xabcd, 0x26 => 0x1234], [], 8,
        true), 'results' => []],
        ['name' => 'palettes', 'method' => $d, 'args' => [], 'writes' => [[(A5 - 0x10e4), 4, HOOKS[-0x10e4]]],
        'results' => []], ...initCases(), ...importCases(), ...pilotCases(), ...prefsCases(), ...scanCases(),
        ...configureCases(), ...layoutCases(), ...paletteMapCases(), ...colourCheckCases(), ...menuCases(),
        ...missionCases(), ...sessionCases(), ...soundCases(), ...updateCases(), ...flightCases(), ...quitCases(),
        ...pollCases(), ...redrawCases(), ...drawServiceCases(), ...labsCases(), ...strlenCases(), ...$serviceTableCases,
        ['name' => 'main: overlay loaded, new mission at once', 'method' => 'main', 'args' => [],
        'a7' => (STACK_TOP - 4), 'writes' => [[(A5 - 0x1070), 2, 1], [(A5 - 0x1048), 4, IMAGE]],
        'results' => ['jt:0x1fa' => [1], 'jt:0x22a' => [0x123456]]],
        ['name' => 'main: loader returned 0', 'method' => 'main', 'args' => [], 'a7' => (STACK_TOP - 4),
        'writes' => [[(A5 - 0x1070), 2, 1], [(A5 - 0x1048), 4, IMAGE]],
        'results' => ['jt:0x1fa' => [0], 'jt:0x22a' => [0x1000]]],
        ['name' => 'main: loaded but no overlay image', 'method' => 'main', 'args' => [], 'a7' => (STACK_TOP - 4),
        'writes' => [[(A5 - 0x1070), 2, 1]], 'results' => ['jt:0x1fa' => [1], 'jt:0x22a' => [0x1000]]],
        ['name' => 'reset: bss 0x20, block 0x10', 'method' => 'reset_overlay_state', 'args' => [],
        'writes' => overlay(0x10, 8, 0x20, 0x10), 'results' => ['jt:0x252' => [0x10], 'trap:0xa975' => [0x55aa]]],
        ['name' => 'reset: no bss, empty block', 'method' => 'reset_overlay_state', 'args' => [],
        'writes' => overlay(0x20, 0, 0, 0), 'results' => ['jt:0x252' => [0], 'trap:0xa975' => [1]]],
        ['name' => 'reset: odd sizes', 'method' => 'reset_overlay_state', 'args' => [],
        'writes' => overlay(0x12, 6, 0x13, 0x7), 'results' => ['jt:0x252' => [7], 'trap:0xa975' => [0x7fffffff]]]];
}

/**
 * labs (CODE 2 +0x1e, JT $522; C: long): the absolute value (0x80000000 stays itself); D0's low word compared.
 */
function labsCases(): array
{
    $cases = [];
    foreach ([0, 5, 0xfffffffb, 0x12345, 0xfffedcbb, 0x80000000, 0x7fffffff] as $v) {
        $cases[] = ['name' => sprintf('labs: 0x%x', $v), 'method' => 'labs_jt', 'args' => [$v],
            'stack' => [[4, $v]], 'a7' => ((STACK_TOP - 4) - 4), 'writes' => [], 'results' => []];
    }
    return $cases;
}

/**
 * strlen (CODE 2 +0x3e8, JT $56a; C: string): the bytes before the zero; D0's low word compared.
 */
function strlenCases(): array
{
    $out = [];
    foreach (["", 'Mission', 'Lt. Smith was shot down over Leyte Gulf.',
        implode(array_map(chr(...), range(1, 200 - 1)))] as $text) {
        $at = 0x1d000;
        $characters = [];
        foreach (array_values(unpack('C*', $text)) as $k => $b) {
            $characters[] = [($at + $k), 1, $b];
        }
        $w = [...$characters, ...[[($at + strlen($text)), 1, 0]]];
        $out[] = ['name' => sprintf('strlen: %d bytes', strlen($text)), 'method' => 'strlen_jt', 'args' => [$at],
            'stack' => [[4, $at]], 'a7' => ((STACK_TOP - 4) - 4), 'writes' => $w, 'results' => []];
    }
    return $out;
}

/**
 * The overlay's two drawing services ($3e2 / $432), A5-safe (CurrentA5 0x904 = A5), with the colour helpers
 * (set_draw_color_index / set_back_color_index), the notched frame builder (+0x115c) and the beveled box builder
 * (+0x1490) running as Leyte's code: the notched frame pair painted / filled, with and without its marker rects (a
 * frame wide enough for each divide), at depth 8 and at depth 1 (the pattern slot $1e2); the six-segment indicator
 * over a few bit patterns (the rects stepping right and down).
 */
function drawServiceCases(): array
{
    $PORT = 0x1d800;
    $POLYS = ['trap:0xa8cb' => [0x1da00, 0x1db00], 'jt:0x1e2' => array_fill(0, 12, 0x1dc00)];
    $base = [[0x904, 4, A5], [(A5 - 0x168a), 4, $PORT], [($PORT + 0x34), 2, 3], [($PORT + 0x36), 2, 5],
        [(A5 - 0x13f8), 2, 8], [(A5 - 0x1206), 2, 2], [(A5 - 0x1204), 2, 4], [(A5 - 0x1202), 2, 6],
        [(A5 - 0x120c), 2, 0x150], [(A5 - 0x1214), 2, 0x20]];
    $frame = [[(A5 - 0x1216), 2, 0x30], [(A5 - 0x1214), 2, 0x20], [(A5 - 0x1212), 2, 0x70],
        [(A5 - 0x1210), 2, 0xb7]];
    $colourEntries = [];
    foreach (range(0, 8 - 1) as $k) {
        foreach ([0, 2, 4] as $j) {
            $colourEntries[] = [((0x1d900 + (6 * $k)) + $j), 2, ((0x1111 * ($k + 1)) + $j)];
        }
    }
    $colours = [...[[(A5 - 0x1438), 2, 0], [(A5 - 0x1436), 2, 0], [(A5 - 0x1434), 4, 0x1d900]], ...$colourEntries];
    $out = [];
    foreach ([['painted, no marker', [1, 3, 5, 0], []], ['filled, marker', [0, 3, 5, 1], []],
        ['painted, marker, a narrow frame', [1, 7, 1, 1], [[(A5 - 0x1210), 2, 0x2b]]],
        ['filled, marker, depth 1', [0, 2, 4, 1], [[(A5 - 0x13f8), 2, 1]]]] as [$name, $args, $extra]) {
        $arguments = [];
        foreach ($args as $v) {
            $arguments[] = [4, $v];
        }
        $out[] = ['name' => 'notched frame pair: '.$name, 'method' => 'draw_notched_frame_pair_marked_a5safe',
            'args' => $args, 'stack' => $arguments, 'a7' => ((STACK_TOP - 16) - 4),
            'writes' => [...$base, ...$frame, ...$colours, ...$extra], 'results' => $POLYS];
    }
    $box = [[(A5 - 0x11d8), 2, 0x40], [(A5 - 0x11d6), 2, 0x10], [(A5 - 0x11d4), 2, 0x48], [(A5 - 0x11d2), 2, 0x20]];
    foreach (range(0, 6 - 1) as $k) {
        foreach ([[0, (0x40 + (2 * $k))], [2, (0x10 + (0xc * $k))], [4, (0x48 + (2 * $k))],
            [6, (0x20 + (0xc * $k))]] as [$j, $v]) {
            $box[] = [(((A5 - 0x1200) + (8 * $k)) + $j), 2, $v];
        }
    }
    foreach ([['all clear', 0], ['all set', 0x3f], ['alternating', 0x15], ['a negative argument', -2]] as [$name,
        $bits]) {
        $out[] = ['name' => 'six-segment indicator: '.$name, 'method' => 'draw_six_segment_indicator_a5safe',
            'args' => [($bits & 0xffffffff)], 'stack' => [[4, ($bits & 0xffffffff)]], 'a7' => ((STACK_TOP - 4) - 4),
            'writes' => [...$base, ...$box, ...$colours], 'results' => $POLYS];
    }
    $out[] = ['name' => 'six-segment indicator: depth 1', 'method' => 'draw_six_segment_indicator_a5safe',
        'args' => [0x2a], 'stack' => [[4, 0x2a]], 'a7' => ((STACK_TOP - 4) - 4),
        'writes' => [...$base, ...$box, ...$colours, [A5 - 0x13f8, 2, 1]], 'results' => $POLYS];
    return $out;
}

/** Encode the first 0x34 bytes of a synthetic parameter block as longs. */
function parameterBlock(array $words): array
{
    $bytes = str_repeat("\0", 0x34);
    foreach ($words as $offset => $value) {
        $bytes = substr_replace($bytes, pack('n', $value), $offset, 2);
    }

    return array_values(unpack('N*', $bytes));
}

function cases(): iterable
{
    foreach (build() as $case) {
        $returns = $pointers = [];
        foreach ($case['results'] as $target => $values) {
            $parts = explode(':', $target);
            if (count($parts) === 3) {
                [, $kind, $address] = $parts;
                $pointers[$kind][hexdec($address)] = $values;
            } else {
                [$kind, $address] = $parts;
                $returns[$kind][hexdec($address)] = $values;
            }
        }
        $method = $case['method'];
        $options = ['recordStackPointer' => isset($case['a7']), 'real' => REAL[$method] ?? []];
        if ($method !== 'poll_and_dispatch_event') {
            $options['stopAfterFirstCall'] = POLL;
        }
        if (in_array($method, WORD_RESULT, true)) {
            $options['d0Mask'] = 0xffff;
        }
        yield [$case['name'], $method, $case['args'], $case['stack'] ?? [], $case['writes'], $returns, $pointers,
            $options];
    }
}

if (realpath($argv[0] ?? '') === __FILE__) {
    try {
        $root = dirname(__DIR__, 2);
        $fixture = recordCases($root, 'ID02', ROUTINES, STUBS, cases(), ['event_loop_passes' => 1]);
        exit(outputCases($root, 'ID02', $fixture, in_array('--check', $argv, true)));
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        exit(1);
    }
}
