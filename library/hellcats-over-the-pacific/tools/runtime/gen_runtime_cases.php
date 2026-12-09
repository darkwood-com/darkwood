<?php

declare(strict_types=1);

namespace Hellcats\Runtime\OriginalFixtures;

use Throwable;

use function Hellcats\Original\segmentByteWrites;
use function Hellcats\Runtime\g;
use function Hellcats\Runtime\recordRuntimeCase;
use function Hellcats\Runtime\strncmpCases;

use const Hellcats\Runtime\DIALOG;
use const Hellcats\Runtime\GET_DITEM;
use const Hellcats\Runtime\SET_CTL_VALUE;
use const Hellcats\Runtime\SET_DITEM;

require_once __DIR__.'/runtime_fixtures.php';
require_once dirname(__DIR__).'/leyte/leyte-runtime-map.php';

const STR_A = 0xa000;
const PLAYER = 0x1b738;
const CTL = 0x20000;
const OBJ = 0x20800;

function strlenCases(): array
{
    $out = [];
    foreach (['', 'a', 'POW!',
        'Well bud, looks like you bought the farm on that one!',
        implode(array_map(chr(...), range(1, 255)))] as $text) {
        $out[] = ['name' => sprintf('strlen %s', strlen($text)), 'routine' => 'id02_03e8', 'segment' => 'ID02',
            'address' => 0x3e8, 'args' => [STR_A], 'writes' => segmentByteWrites(STR_A, $text."\0")];
    }
    return $out;
}

function groundZoneCases(): array
{
    $out = [['name' => 'no player', 'routine' => '_04b0', 'segment' => 'overlay', 'address' => 0x4b0, 'args' => [],
        'writes' => [[PLAYER, 4, 0]]]];
    foreach ([[692, 625], [(625 + 4999), 625], [(625 + 5000), 625], [100000, 0], [-50000, 625],
        [0x7ffffff0, -100]] as [$y, $ground]) {
        $out[] = ['name' => sprintf('y %s ground %s', $y, $ground), 'routine' => '_04b0', 'segment' => 'overlay',
            'address' => 0x4b0, 'args' => [],
            'writes' => [[PLAYER, 4, CTL], [CTL, 4, OBJ], [(CTL + 0x2e), 4, ($ground & 0xffffffff)],
            [(OBJ + 0x1c), 4, ($y & 0xffffffff)]]];
    }
    return $out;
}

function gateCases(): array
{
    $cases = [];
    foreach ([0, 1, 0x7fff, 0xffff] as $v) {
        $cases[] = ['name' => sprintf('arm_restore_gate from %s', $v), 'routine' => 'id05_08b2',
            'segment' => 'ID05', 'address' => 0x8b2, 'args' => [], 'writes' => [[g(-0xbc), 2, $v]],
            'check' => [[g(-0xbc), 2]], 'void' => true];
    }
    return $cases;
}

function greyMapCases(): array
{
    $cases = [];
    foreach ([0, 0x123456, 0xffffffff] as $v) {
        $cases[] = ['name' => sprintf('grey map 0x%x', $v), 'routine' => 'id06_00ee', 'segment' => 'ID06',
            'address' => 0xee, 'args' => [], 'writes' => [[g(-0x1ede), 4, $v]]];
    }
    return $cases;
}

function eraseHookCases(): array
{
    $cases = [];
    foreach ([0, 1, 0xffff] as $v) {
        $cases[] = ['name' => sprintf('1-bit erase hook from 0x%x', $v), 'routine' => '_16208',
            'segment' => 'overlay', 'address' => 0x16208, 'args' => [],
            'writes' => [[0x1da8c, 2, $v], [0x1da8e, 2, 0x5a5a]], 'check' => [[0x1da8c, 4]], 'void' => true];
    }
    return $cases;
}

const HANDLES = [-0x11f6, -0x11dc, -0x11d4, -0x12b0];
const KEPT = [-0x11f2, -0x11d8, -0x11d0, -0x12ac];

function sessionCases(): array
{
    $out = [];
    foreach ([0, 1, 2] as $depth) {
        foreach ([0, 1] as $flag) {
            $writes = [[g(-0x14f4), 2, $depth], [g(-0x1348), 2, $flag]];
            foreach (HANDLES as $k => $h) {
                $master = (0x30000 + (0x10 * $k));
                array_push($writes, [g($h), 4, $master], [$master, 4, (0xff000000 | (0x123450 + (0x100 * $k)))],
                    [g(KEPT[$k]), 4, 0xdeadbeef]);
            }
            $retainedPointers = [];
            foreach (KEPT as $a) {
                $retainedPointers[] = [g($a), 4];
            }
            $check = [[g(-0x14f4), 2], ...$retainedPointers];
            $out[] = ['name' => sprintf('lock_session_handles depth %s flag %s', $depth, $flag),
                'routine' => 'id02_095a', 'segment' => 'ID02', 'address' => 0x95a, 'args' => [],
                'writes' => $writes, 'check' => $check, 'void' => true, 'stubs' => [0x272, 0x27a]];
            if (($depth > 0 && $flag === 0)) {
                $out[] = ['name' => sprintf('unlock_session_handles depth %s', $depth), 'routine' => 'id02_09fa',
                    'segment' => 'ID02', 'address' => 0x9fa, 'args' => [], 'writes' => $writes,
                    'check' => [[g(-0x14f4), 2]], 'void' => true, 'stubs' => [0x272, 0x27a]];
            }
        }
    }
    return $out;
}

function settingsSaveCases(): array
{
    $cases = [];
    foreach ([0, 1, 0x8000] as $f) {
        $cases[] = ['name' => sprintf('save_changed_settings flag %s', $f), 'routine' => 'id02_2da0',
            'segment' => 'ID02', 'address' => 0x2da0, 'args' => [],
            'writes' => [[g(-0x138a), 2, $f], [g(-0x13ac), 4, 0]], 'check' => [[g(-0x138a), 2]], 'void' => true,
            'traps' => [0xa9aa => 4, 0xa9b0 => 4]];
    }
    return $cases;
}

function screenGlobalsCases(): array
{
    $writes = [[g(-0x1036), 4, 0], [g(-0x1346), 4, 0x700000], [g(-0x134a), 2, 0x8280], [g(-0x1348), 2, 1],
        [g(-0x1382), 4, 0x11111111], [g(-0x1378), 2, 0x2222], [g(-0x1312), 2, 0x3333]];
    return [['name' => 'restore_screen_globals', 'routine' => 'id02_4d96', 'segment' => 'ID02', 'address' => 0x4d96,
        'args' => [], 'writes' => $writes, 'check' => [[g(-0x1382), 4], [g(-0x1378), 2], [g(-0x1312), 2]],
        'void' => true, 'traps' => [0xaa31 => 4]]];
}

const CARRIER = 0x28000;
const CCTL = 0x28100;
const FACES = 0x28200;
const IDX = 0x28300;
const VERTS = 0x28400;
const POBJ = 0x28600;
const PCTL = 0x28700;
const PDEF = 0x28800;
const CONTACT = 0x28900;
const PAIRS = 0x28a00;

function carrierWrites(
    int $px,
    int $pz,
    int $angle = 0,
    int $kind = 1,
    int $replay = 0,
    int $shift = 0,
    bool $cached = false,
    int $deckY = 625,
): array {
    $w = [[(CARRIER + 8), 4, CCTL], [(CARRIER + 0x48), 4, FACES], [(CARRIER + 0x3a), 2, 2],
        [(CARRIER + 0x44), 4, VERTS], [(CARRIER + 0x34), 2, $shift], [(CCTL + 0x20), 2, ($angle & 0xffff)],
        [(CCTL + 0x50), 2, ($cached ? 0 : 0xffff)], [(CCTL + 0x52), 2, ($cached ? 1 : 0xffff)],
        [(CCTL + 0x54), 2, ($cached ? 0x111 : 0)]];
    foreach ([[1, 0x60, 1], [3, 0x30, 5]] as $f => [$tag, $surface, $first]) {
        $face = (FACES + (0x20 * $f));
        array_push($w, [($face + 0x14), 2, 4], [($face + 0x16), 1, $surface], [($face + 0x17), 1, $tag],
            [($face + 0x18), 4, (IDX + (0x10 * $f))]);
        foreach (range(0, 3) as $k) {
            $w[] = [((IDX + (0x10 * $f)) + (2 * $k)), 2, ($first + $k)];
        }
    }
    $squares = [1 => [2000, $deckY], 5 => [300, $deckY]];
    foreach ($squares as $first => [$half, $y]) {
        foreach ([[-1, -1], [1, -1], [1, 1], [-1, 1]] as $k => [$sx, $sz]) {
            $v = (VERTS + (12 * ($first + $k)));
            array_push($w, [$v, 4, (($sx * $half) & 0xffffffff)], [($v + 4), 4, $y],
                [($v + 8), 4, (($sz * $half) & 0xffffffff)]);
        }
    }
    array_push($w, [(POBJ + 8), 4, PCTL], [(POBJ + 0x18), 4, ($px & 0xffffffff)],
        [(POBJ + 0x20), 4, ($pz & 0xffffffff)], [(PCTL + 4), 4, PDEF], [PDEF, 2, $kind], [(PCTL + 0x2e), 4, 0x7777],
        [(PCTL + 0x2c), 1, 0x11], [(PCTL + 0x63f), 1, 0], [CONTACT, 4, POBJ], [(CONTACT + 4), 4, CARRIER],
        [(CONTACT + 0xc), 2, 0], [(CONTACT + 0xe), 2, 0], [0x1b870, 2, $replay], [0x1b85a, 2, 4], [0x1b85c, 2, 0],
        [0x1b860, 4, PAIRS], [PAIRS, 4, 0], [(PAIRS + 4), 4, 0]);
    return $w;
}

function carrierCases(): array
{
    $check = [[(CCTL + 0x50), 2], [(CCTL + 0x52), 2], [(CCTL + 0x54), 2], [(PCTL + 0x2e), 4], [(PCTL + 0x2c), 1],
        [(PCTL + 0x63f), 1], [0x1b85c, 2], [PAIRS, 4], [(PAIRS + 4), 4]];
    $variants = [['over the deck', ['px' => 1000, 'pz' => -1500]], ['over the wire zone', ['px' => 0, 'pz' => 0]],
        ['off the deck', ['px' => 5000, 'pz' => 5000]],
        ['heeled over', ['px' => 1000, 'pz' => -1500, 'angle' => 0x1000]],
        ['in a replay', ['px' => 1000, 'pz' => -1500, 'replay' => 1]],
        ['a big type over the wires', ['px' => 0, 'pz' => 0, 'kind' => 5]],
        ['deck shift 2', ['px' => 1000, 'pz' => -1500, 'shift' => 2]],
        ['faces cached', ['px' => 1000, 'pz' => -1500, 'cached' => true]],
        ['deck below zero', ['px' => 1000, 'pz' => -1500, 'deckY' => -40]]];
    $cases = [];
    foreach ($variants as [$name, $kw]) {
        $cases[] = ['name' => sprintf('carrier_deck_contact %s', $name), 'routine' => '_15134',
            'segment' => 'overlay', 'address' => 0x15134, 'args' => [CARRIER, POBJ, CONTACT],
            'writes' => carrierWrites(...$kw), 'check' => $check, 'void' => true, 'image' => true];
    }
    return $cases;
}

const SERVICE_SLOTS = [-0x1122, -0x111a, -0x111e, -0x1116, -0x1112, -0x10f2, -0x10ee, -0x10ea, -0x1106, -0x10fe,
    -0x1102, -0x10fa, -0x10f6, -0x110e, -0x110a, -0x10de, -0x10da, -0x10d6, -0x10d2, -0x10ce, -0x10ca, -0x10c6,
    -0x1310, -0x130c, -0x1308, -0x1304, -0x10c2, -0x10be, -0x10ba, -0x10b6, -0x10b2, -0x10ae, -0x10aa, -0x10a6,
    -0x10e6, -0x10e2];

/**
 * The table's 34 slots (and the two it leaves, -0x10e6 / -0x10e2), each primed with a marker.
 */
function serviceTableCases(): array
{
    $writes = [];
    foreach (SERVICE_SLOTS as $a) {
        $writes[] = [g($a), 4, 0xa5a5a5a5];
    }
    $cases = [];
    foreach ([0x200000, 0x80000] as $free) {
        $serviceChecks = [];
        foreach (SERVICE_SLOTS as $a) {
            $serviceChecks[] = [g($a), 4];
        }
        $cases[] = ['name' => sprintf('install_overlay_service_table FreeMem 0x%x', $free),
            'routine' => 'id02_1b42', 'segment' => 'ID02', 'address' => 0x1b42, 'args' => [], 'writes' => $writes,
            'check' => $serviceChecks, 'void' => true, 'pascal' => ['0x212' => [0, $free], '0x232' => [4, 0x55550000]]];
    }
    return $cases;
}

const PANEL_HANDLES = [-0x11f6, -0x11dc, -0x11d4, -0x12b0];

/**
 * The four panel handles (some null), released by ReleaseResource when the scenery record
 * (*(A5 - 0x13b2) + 0x160 * A5 - 0x211e) has its word +0xc set, else by DisposeHandle.
 */
function panelReleaseCases(): array
{
    $out = [];
    [$records, $master] = [0x29000, 0x29800];
    foreach ([0, 1] as $stored) {
        foreach ([[1, 1, 1, 1], [1, 0, 1, 0], [0, 0, 0, 0]] as $present) {
            $writes = [[g(-0x13b2), 4, $master], [$master, 4, $records], [g(-0x211e), 2, 2],
                [(($records + (0x160 * 2)) + 0xc), 2, $stored]];
            foreach (array_map(null, PANEL_HANDLES, $present) as $k => [$h, $on]) {
                $writes[] = [g($h), 4, ($on ? (0x2a000 + (0x10 * $k)) : 0)];
            }
            $handleChecks = [];
            foreach (PANEL_HANDLES as $h) {
                $handleChecks[] = [g($h), 4];
            }
            $out[] = ['name' => sprintf('release_panel_bitmaps stored %s handles %s', $stored,
                implode(array_map(strval(...), $present))), 'routine' => 'id03_59f4', 'segment' => 'ID03',
                'address' => 0x59f4, 'args' => [], 'writes' => $writes, 'check' => $handleChecks, 'void' => true,
                'traps' => [0xa9a3 => 4], 'pascal' => ['0x25a' => [4, null]], 'log_calls' => true];
        }
    }
    return $out;
}

/**
 * report_panel_store_failure: with the flag A5 - 0x14a0 set, JT $462 then JT $4ba (the caution
 * alert, the message at *(A5 - 0xf42) and 0), the flag cleared. The two calls are stubbed alike
 * on both sides (the real ones open an alert).
 */
function storeFailureCases(): array
{
    $cases = [];
    foreach ([0, 1] as $f) {
        $cases[] = ['name' => sprintf('report_panel_store_failure flag %s', $f), 'routine' => 'id04_0432',
            'segment' => 'ID04', 'address' => 0x432, 'args' => [],
            'writes' => [[g(-0x14a0), 2, $f], [g(-0xf42), 4, 0x2b000]], 'check' => [[g(-0x14a0), 2]],
            'void' => true, 'c_stubs' => ['0x462' => [[], 0], '0x4ba' => [[4, 2], 0]], 'log_calls' => true];
    }
    return $cases;
}

const RENDER_SLOTS = [-0x1eda, -0x1ede, -0x1cd6, -0x1cd2, -0x1cce];

/**
 * release_render_buffers: the pattern tables (A5 - 0x1eda / - 0x1ede), the edge pool (- 0x1cd6),
 * the row table (- 0x1cd2, its blocks at +4 / +0x1c / +0x20) and the raster target (- 0x1cce), some
 * null, each aligned block's allocation (*(block - 8)) given to DisposPtr (JT $23a, Pascal, a stub
 * logging it) and each pointer cleared.
 */
function renderBuffersCases(): array
{
    $out = [];
    foreach ([[1, 1, 1, 1, 1], [0, 1, 0, 1, 0], [1, 0, 1, 0, 1], [0, 0, 0, 0, 0]] as $present) {
        foreach ([[1, 1, 1], [1, 0, 1]] as $rows) {
            $writes = [];
            foreach (array_map(null, RENDER_SLOTS, $present) as $k => [$slot, $on]) {
                $block = (0x2d000 + (0x100 * $k));
                array_push($writes, [g($slot), 4, ($on ? $block : 0)], [($block - 8), 4, (0x2e000 + (0x10 * $k))]);
            }
            foreach (array_map(null, [4, 0x1c, 0x20], $rows) as $j => [$off, $on]) {
                $block = (0x2d800 + (0x100 * $j));
                array_push($writes, [(0x2d300 + $off), 4, ($on ? $block : 0)],
                    [($block - 8), 4, (0x2e800 + (0x10 * $j))]);
            }
            $bufferChecks = [];
            foreach (RENDER_SLOTS as $slot) {
                $bufferChecks[] = [g($slot), 4];
            }
            $out[] = ['name' => sprintf('release_render_buffers %s rows %s',
                implode(array_map(strval(...), $present)), implode(array_map(strval(...), $rows))),
                'routine' => 'id06_0858', 'segment' => 'ID06', 'address' => 0x858, 'args' => [],
                'writes' => $writes, 'check' => $bufferChecks, 'void' => true, 'pascal' => ['0x23a' => [4, null]],
                'log_calls' => true];
        }
    }
    return $out;
}

const HOOK = 0x2c000;

/**
 * redraw_panel_readouts_locked and end_overlay_session: the overlay hook (A5 - 0x1072 /
 * - 0x1076) at the stub HOOK, the session handles locked / unlocked around it (HLock / HUnlock
 * logged with the handles), the sound off and its twenty slots empty (release_sound_slots then
 * calls nothing), DrawMenuBar when the bar was hidden (A5 - 0x1028).
 */
function sessionHookCases(): array
{
    $handles = static function (bool $set, int $depth): array {
        $w = [[g(-0x14f4), 2, $depth], [g(-0x1348), 2, 0]];
        foreach (HANDLES as $k => $h) {
            array_push($w, [g($h), 4, ($set ? (0x30000 + (0x10 * $k)) : 0)],
                [(0x30000 + (0x10 * $k)), 4, (0x123450 + (0x100 * $k))]);
        }
        return $w;
    };
    $out = [];
    foreach ([true, false] as $set) {
        $out[] = ['name' => sprintf('redraw_panel_readouts_locked handles %s', ($set ? 'set' : 'null')),
            'routine' => 'id02_0a26', 'segment' => 'ID02', 'address' => 0xa26, 'args' => [], 'void' => true,
            'log_calls' => true, 'writes' => [...$handles($set, 0), [g(-0x1072), 4, HOOK]],
            'check' => [[g(-0x14f4), 2]], 'code_stubs' => [sprintf('0x%x', HOOK)],
            'pascal' => ['0x272' => [4, null], '0x27a' => [4, null]]];
    }
    foreach ([0, 1] as $bar) {
        $scratchClears = [];
        foreach (range(0, 19) as $k) {
            $scratchClears[] = [(g(-0xd62) + (4 * $k)), 4, 0];
        }
        $out[] = ['name' => sprintf('end_overlay_session menu bar hidden %s', $bar), 'routine' => 'id02_04a4',
            'segment' => 'ID02', 'address' => 0x4a4, 'args' => [], 'void' => true, 'log_calls' => true,
            'writes' => [...$handles(true, 1),
            [g(-0x1076), 4, HOOK], [g(-0x12ee), 2, 0], [g(-0x1028), 2, $bar], ...$scratchClears],
            'check' => [[g(-0x14f4), 2]], 'code_stubs' => [sprintf('0x%x', HOOK)], 'traps' => [0xa937 => 0],
            'pascal' => ['0x272' => [4, null], '0x27a' => [4, null]]];
    }
    return $out;
}

function dialogItemCases(): array
{
    $out = [];
    $get = GET_DITEM + ['outs' => ['2' => [2, [0x0080]], '1' => [4, [0x11111111]],
        '0' => [8, [[0x00100020, 0x00300040]]]]];
    foreach ([[2, 1], [9, 3]] as [$item, $default]) {
        $out[] = ['name' => sprintf('install_default_ring_item item %s default %s', $item, $default),
            'routine' => 'id04_01b8', 'segment' => 'ID04', 'address' => 0x1b8, 'args' => [DIALOG, $item, $default],
            'arg_sizes' => [4, 2, 2], 'void' => true, 'log_calls' => true, 'writes' => [[g(-0x225e), 2, 0x7777]],
            'check' => [[g(-0x225e), 2]], 'trap_specs' => ['0xa98d' => $get, '0xa98e' => SET_DITEM]];
    }
    $items = 0x2b100;
    $get = GET_DITEM + ['outs' => ['1' => [4, [0x1000, 0x2000, 0x3000]]]];
    foreach ([4, 5, 6, 7, 3] as $selected) {
        $out[] = ['name' => sprintf('set_radio_group_selection %s of 4..6', $selected), 'routine' => 'id04_02dc',
            'segment' => 'ID04', 'address' => 0x2dc, 'args' => [DIALOG, $items, 3, $selected],
            'arg_sizes' => [4, 4, 2, 2], 'void' => true, 'log_calls' => true,
            'writes' => [[$items, 2, 4], [($items + 2), 2, 5], [($items + 4), 2, 6]],
            'trap_specs' => ['0xa98d' => $get, '0xa963' => SET_CTL_VALUE]];
    }
    return $out;
}

/**
 * track_summary_text_click: GetPort / SetPort / GlobalToLocal, FindControl at the event's
 * where; on the scroll bar (A5 - 0x2236) TrackControl, the thumb (129) without an action and then
 * sync_text_scroll_to_control (GetCtlValue, TEScroll when the text must move), other parts with
 * the action at slot $16a; 1 then, 0 otherwise.
 */
function clickCases(): array
{
    [$event, $bar, $other, $teH, $te] = [0x2c800, 0x2c700, 0x2c780, 0x2c600, 0x2c500];
    $writes = [[($event + 0xa), 4, 0x00500060], [g(-0x2236), 4, $bar], [g(-0x223a), 4, $teH], [$teH, 4, $te],
        [$te, 2, 10], [($te + 8), 2, 42], [($te + 0x18), 2, 16]];
    $out = [];
    foreach ([['nothing hit', 0, 0, 0], ['another control', 20, $other, 0], ['the bar\'s arrow', 20, $bar, 0],
        ['the thumb, text to move', 129, $bar, 1], ['the thumb, text in place', 129, $bar, 2]] as [$name, $part,
        $ctl, $value]) {
        $specs = ['0xa874' => ['sizes' => [4], 'outs' => ['0' => [4, [0x2c900]]]],
            '0xa873' => ['sizes' => [4], 'log' => [0]], '0xa871' => ['sizes' => [4], 'deref' => ['0' => 1]],
            '0xa96c' => ['sizes' => [4, 4, 4], 'log' => [1, 2], 'outs' => ['0' => [4, [$ctl]]],
            'result' => [2, [$part]]],
            '0xa968' => ['sizes' => [4, 4, 4], 'log' => [0, 1, 2], 'result' => [2, [$part]]],
            '0xa960' => ['sizes' => [4], 'log' => [0], 'result' => [2, [$value]]],
            '0xa9dd' => ['sizes' => [4, 2, 2], 'log' => [0, 1, 2]]];
        $out[] = ['name' => sprintf('track_summary_text_click %s', $name), 'routine' => 'id04_1752',
            'segment' => 'ID04', 'address' => 0x1752, 'args' => [DIALOG, $event], 'd0_size' => 2,
            'log_calls' => true, 'writes' => $writes, 'trap_specs' => $specs];
    }
    return $out;
}

/**
 * quit_application: confirm_end_mission ($13a) must answer 2; with changed settings
 * ask_save_changes ($ba) is asked: 1 saves (save_changed_settings), 2 cancels, others go on; the
 * game window hidden when shown (A5 - 0x14c6), then ExitToShell. Both questions, HideWindow and
 * ExitToShell are stubs (ExitToShell returns here).
 */
function quitCases(): array
{
    $out = [];
    $window = 0x2ca00;
    foreach ([[0, 1, 1, 1], [2, 0, 0, 1], [2, 1, 1, 1], [2, 1, 2, 1], [2, 1, 3, 0]] as [$confirm, $changed, $answer,
        $shown]) {
        $specs = ['0xa916' => ['sizes' => [4], 'log' => [0]], '0xa9f4' => ['sizes' => []],
            '0xa9aa' => ['sizes' => [4], 'log' => [0]], '0xa9b0' => ['sizes' => [4], 'log' => [0]]];
        $out[] = ['name' => sprintf('quit_application confirm %s changed %s answer %s shown %s', $confirm, $changed,
            $answer, $shown), 'routine' => 'id02_2eaa', 'segment' => 'ID02', 'address' => 0x2eaa, 'args' => [],
            'void' => true, 'log_calls' => true, 'id01' => true,
            'writes' => [[g(-0x138a), 2, $changed], [g(-0x14c6), 2, $shown], [g(-0x14ca), 4, $window],
            [g(-0x13ac), 4, 0x2cb00]], 'check' => [[g(-0x138a), 2]],
            'c_stubs' => ['0x13a' => [[], $confirm], '0xba' => [[], $answer]], 'trap_specs' => $specs];
    }
    return $out;
}

/**
 * draw_rank_insignia (a Pascal user item): the pilot's rank (roster record +0x22) gives
 * GetCIcon(256 + rank); the item's box keeps its top and right and takes the icon's size from
 * its PixMap bounds (+6); PlotCIcon there, DisposCIcon.
 */
function rankInsigniaCases(): array
{
    $out = [];
    [$rosterH, $records, $iconH, $icon] = [0x2cc00, 0x2d000, 0x2cd00, 0x2ce00];
    foreach ([[0, 0], [3, 2], [5, 7]] as [$rank, $pilot]) {
        $writes = [[g(-0x13a8), 4, $rosterH], [$rosterH, 4, $records], [g(-0x13a4), 2, $pilot],
            [(($records + (64 * $pilot)) + 0x22), 2, $rank], [$iconH, 4, $icon], [($icon + 6), 4, 0x00000000],
            [($icon + 10), 4, (0x00200020 + (0x10000 * $rank))]];
        $specs = ['0xa98d' => GET_DITEM + ['outs' => ['0' => [8, [[0x0004011e, 0x0024013e]]]]],
            '0xaa1e' => ['sizes' => [2], 'log' => [0], 'result' => [4, [$iconH]]],
            '0xaa1f' => ['sizes' => [4, 4], 'log' => [0], 'deref' => ['1' => 2]],
            '0xaa25' => ['sizes' => [4], 'log' => [0]]];
        $out[] = ['name' => sprintf('draw_rank_insignia rank %s', $rank), 'routine' => 'id04_1b3e',
            'segment' => 'ID04', 'address' => 0x1b3e, 'args' => [DIALOG, 15], 'arg_sizes' => [4, 2],
            'pascal_call' => true, 'void' => true, 'log_calls' => true, 'writes' => $writes,
            'trap_specs' => $specs];
    }
    return $out;
}

/**
 * draw_mission_awards (a Pascal user item): the item's box framed (frame_dialog_item_box:
 * SetPort, GetDItem, InsetRect -2, PenSize 1, FrameRect, the port restored); in the dialog,
 * clipped to the rect of the port at A5 - 0x160c, each medal of the pilot's record +0x26 (bit k)
 * framed 60 x 18 in three columns over the box and its cicn (512 + k) plotted at the frame's top
 * right at the icon's size (GetCIcon, PlotCIcon, DisposCIcon).
 */
function missionAwardsCases(): array
{
    $out = [];
    [$rosterH, $records, $iconH, $icon, $port] = [0x2cc00, 0x2d000, 0x2cd00, 0x2ce00, 0x2cf00];
    foreach ([[0, 0], [1, 1], [181, 4], [0xff, 9]] as [$medals, $pilot]) {
        $writes = [[g(-0x13a8), 4, $rosterH], [$rosterH, 4, $records], [g(-0x13a4), 2, $pilot],
            [(($records + (64 * $pilot)) + 0x26), 2, $medals], [$iconH, 4, $icon], [($icon + 6), 4, 0],
            [($icon + 10), 4, 0x00100020], [g(-0x160c), 4, $port], [($port + 0x10), 4, 0x00000000],
            [($port + 0x14), 4, 0x01e00280]];
        $specs = ['0xa873' => ['sizes' => [4], 'log' => [0]], '0xa87b' => ['sizes' => [4], 'deref' => ['0' => 2]],
            '0xa98d' => GET_DITEM + ['outs' => ['0' => [8, [[0x00400100, 0x008001a0]]]]],
            '0xa8a9' => ['sizes' => [2, 2, 4], 'log' => [0, 1], 'deref' => ['2' => 2]],
            '0xa89b' => ['sizes' => [2, 2], 'log' => [0, 1]], '0xa8a1' => ['sizes' => [4], 'deref' => ['0' => 2]],
            '0xa8a8' => ['sizes' => [2, 2, 4], 'log' => [0, 1], 'deref' => ['2' => 2]],
            '0xaa1e' => ['sizes' => [2], 'log' => [0], 'result' => [4, [$iconH]]],
            '0xaa1f' => ['sizes' => [4, 4], 'log' => [0], 'deref' => ['1' => 2]],
            '0xaa25' => ['sizes' => [4], 'log' => [0]]];
        $out[] = ['name' => sprintf('draw_mission_awards medals 0x%x', $medals), 'routine' => 'id04_1dde',
            'segment' => 'ID04', 'address' => 0x1dde, 'args' => [DIALOG, 12], 'arg_sizes' => [4, 2],
            'pascal_call' => true, 'void' => true, 'log_calls' => true, 'writes' => $writes,
            'trap_specs' => $specs];
    }
    return $out;
}

/**
 * track_map_bearing_and_distance (C: dialog, event): the click (the event's where) checked
 * against the map's box (item 8; GetDItem, GlobalToLocal, PtInRect answered by the case); inside,
 * the XOR lines from the centre to each new mouse point (GetMouse / StillDown answered per call)
 * and for each the bearing (the heading service at A5 - 0x1056 writing its word) and the distance
 * (the square root service at A5 - 0x105a) formatted by the C string glue ($4a2, $2fa, $512,
 * $302, stubs) into items 5 and 6 (SetIText); the last line erased, pen size 1, the port back.
 * Frame addresses are not logged (they differ between the two machines).
 */
function mapTrackerCases(): array
{
    $out = [];
    [$event, $settingsH, $settings] = [0x2c400, 0x2c500, 0x2c600];
    [$heading, $root] = [(HOOK + 0x40), (HOOK + 0x80)];
    $box = [0x00200010, 0x00a00110];
    $scenarios = [['outside', 0x00080008, [0], [0x00080008], [0], 0x1000],
        ['drag inside', 0x00500060, [1, 1, 1, 1], [0x00400030, 0x00900100, 0x00900100], [1, 1, 0], 0x0c00],
        ['drag out', 0x00500060, [1, 1, 0, 0], [0x00010001, 0x00010001, 0x00010001], [1, 1, 0], 0x3fff],
        ['no move', 0x00600090, [1, 1], [0x00600090], [0], 0]];
    foreach ($scenarios as [$name, $where, $inside, $points, $down, $angle]) {
        $writes = [[($event + 0xa), 4, $where], [g(-0x13ac), 4, $settingsH], [$settingsH, 4, $settings],
            [($settings + 0x26), 2, 8], [g(-0x1056), 4, $heading], [g(-0x105a), 4, $root], [g(-0x160c), 4, 0x2c700],
            [(0x2c700 + 0x10), 4, 0], [(0x2c700 + 0x14), 4, 0x01e00280], [g(-0xe56), 4, 0x2c800]];
        $insideResults = array_map(static fn (int $value): int => 0x100 * $value, $inside);
        $mouseResults = array_map(static fn (int $value): int => 0x100 * $value, $down);
        $specs = ['0xa873' => ['sizes' => [4], 'log' => [0]],
            '0xa98d' => GET_DITEM + ['outs' => ['0' => [8, [$box]], '1' => [4, [0x2c900]]]],
            '0xa871' => ['sizes' => [4]],
            '0xa8ad' => ['sizes' => [4, 4], 'log' => [1], 'deref' => [0 => 2], 'result' => [2, $insideResults]],
            '0xa89b' => ['sizes' => [2, 2], 'log' => [0, 1]], '0xa89c' => ['sizes' => [2], 'log' => [0]],
            '0xa893' => ['sizes' => [2, 2], 'log' => [0, 1]], '0xa891' => ['sizes' => [2, 2], 'log' => [0, 1]],
            '0xa87b' => ['sizes' => [4], 'deref' => ['0' => 2]],
            '0xa972' => ['sizes' => [4], 'outs' => ['0' => [4, $points]]],
            '0xa974' => ['sizes' => [], 'result' => [2, $mouseResults]], '0xa98f' => ['sizes' => [4, 4], 'log' => [1]]];
        $out[] = ['name' => sprintf('track_map_bearing_and_distance %s', $name), 'routine' => 'id04_3614',
            'segment' => 'ID04', 'address' => 0x3614, 'args' => [DIALOG, $event], 'void' => true,
            'log_calls' => true, 'writes' => $writes, 'trap_specs' => $specs,
            'code_stubs' => [['at' => sprintf('0x%x', $heading), 'longs' => 5, 'outs' => ['6' => [2, $angle]]],
            ['at' => sprintf('0x%x', $root), 'longs' => 1, 'result' => 0x123]],
            'c_stubs' => ['0x4a2' => [[4], 0x2ca00], '0x2fa' => [[4], 0x2cb00], '0x512' => [[], 0],
            '0x302' => [[], 0]]];
    }
    return $out;
}

/**
 * run_map_dialog: nothing in scenario 2; else GetNewDialog(0x89), JT $472, item 8's procedure
 * ($b2, set_dialog_user_item_proc: GetDItem / SetDItem), the default ring (install_default_ring_item),
 * ShowWindow, ModalDialog until OK, DisposDialog. Zoom In / Out are pressed only at the scale's
 * limits (1 / 0x100), where they change nothing and redraw nothing.
 */
function mapDialogCases(): array
{
    $out = [];
    [$settingsH, $settings] = [0x2cf00, 0x2cf80];
    foreach ([['Flight School', 2, 8, [1]], ['OK at once', 4, 8, [1]], ['zoom in at the limit', 4, 1, [3, 3, 1]],
        ['zoom out at the limit', 4, 0x100, [4, 1]]] as [$name, $scenario, $scale, $hits]) {
        $specs = ['0xa97c' => ['sizes' => [4, 4, 2], 'log' => [2], 'result' => [4, [DIALOG]]],
            '0xa915' => ['sizes' => [4], 'log' => [0]],
            '0xa991' => ['sizes' => [4, 4], 'log' => [1], 'outs' => ['0' => [2, $hits]]],
            '0xa983' => ['sizes' => [4], 'log' => [0]],
            '0xa98d' => GET_DITEM + ['outs' => ['2' => [2, [0x0000]], '1' => [4, [0x22222222]],
            '0' => [8, [[0x00100010, 0x00f000f0]]]]], '0xa98e' => SET_DITEM];
        $out[] = ['name' => sprintf('run_map_dialog %s', $name), 'routine' => 'id04_3976', 'segment' => 'ID04',
            'address' => 0x3976, 'args' => [], 'void' => true, 'log_calls' => true,
            'writes' => [[g(-0x12f8), 2, $scenario], [g(-0x13ac), 4, $settingsH], [$settingsH, 4, $settings],
            [($settings + 0x26), 2, $scale]], 'check' => [[($settings + 0x26), 2]],
            'c_stubs' => ['0x472' => [[4], 0]], 'trap_specs' => $specs];
    }
    return $out;
}

/**
 * run_refuel_dialog: the fuel slider starts at the load (A5 - 0x225c = A5 - 0x12d2); GetNewDialog(0x84),
 * JT $472, the default ring, item 3's percent bar ($8a), the bomb radios (items 4..6 at A5 - 0x2240) set to 6,
 * ShowWindow; ModalDialog with the filter at $14a, each hit but OK given to set_radio_group_selection; then
 * get_radio_group_selection (GetCtlValue per radio, the stubs' answers saying which is on): bombs = it - 4,
 * fuel = the slider's value; DisposDialog.
 */
function refuelCases(): array
{
    $out = [];
    $radios = g(-0x2240);
    foreach ([['OK at once', [1], [0, 0, 1], 57], ['1 bomb', [5, 1], [0, 1, 0], 80],
        ['no radio on', [3, 1], [0, 0, 0], 33]] as [$name, $hits, $on, $slider]) {
        $specs = ['0xa97c' => ['sizes' => [4, 4, 2], 'log' => [2], 'result' => [4, [DIALOG]]],
            '0xa915' => ['sizes' => [4], 'log' => [0]],
            '0xa991' => ['sizes' => [4, 4], 'log' => [1], 'outs' => ['0' => [2, $hits]]],
            '0xa983' => ['sizes' => [4], 'log' => [0]],
            '0xa98d' => GET_DITEM + ['outs' => ['2' => [2, [0x0004]], '1' => [4, [0x1000, 0x2000, 0x3000]],
            '0' => [8, [[0x00100010, 0x00200020]]]]], '0xa98e' => SET_DITEM, '0xa963' => SET_CTL_VALUE,
            '0xa960' => ['sizes' => [4], 'log' => [0], 'result' => [2, $on]]];
        $out[] = ['name' => sprintf('run_refuel_dialog %s', $name), 'routine' => 'id04_0e70', 'segment' => 'ID04',
            'address' => 0xe70, 'args' => [], 'void' => true, 'log_calls' => true,
            'writes' => [[g(-0x12d2), 2, $slider], [g(-0x12d0), 2, 2], [g(-0x12f8), 2, 4], [g(-0x225c), 2, 0],
            [$radios, 2, 4], [($radios + 2), 2, 5], [($radios + 4), 2, 6]],
            'check' => [[g(-0x12d2), 2], [g(-0x12d0), 2], [g(-0x225c), 2]], 'c_stubs' => ['0x472' => [[4], 0]],
            'trap_specs' => $specs];
    }
    return $out;
}

/**
 * run_duty_roster_dialog: GetNewDialog(0x82), JT $472; the pilots ranked and pruned (the
 * original's own routines on the case's roster: twenty records, some retired); up to ten active
 * ones listed (SetIText of the rank name, the name and the score through JT $4a2, logged with the
 * score: the tallies +0x28 by the weights at A5 - 0xf5e), the current pilot's name field selected (SelIText); ModalDialog (filter $c2): Cancel
 * returns 0; OK reads each name back (GetIText), compares it (JT $502 strncmp, answered by the
 * case) and copies it (JT $50a) when it differs, the roster changed and written then; the
 * edit field's row (dialog +0xa4) becomes the current pilot. The C string glue is stubbed, the
 * roster's HLock / HUnlock (JT $272 / $27a) are Pascal stubs; no two pilots tie, so the name order
 * (JT $2ea) is never asked (its stub would log it).
 */
function dutyRosterCases(): array
{
    $out = [];
    [$rosterH, $records, $settingsH, $settings, $ranks] = [0x2c200, 0x2d000, 0x2c500, 0x2c600, 0x2c300];
    foreach ([['cancel', [3], 0, [2, 7], 3, 15], ['OK unchanged', [1], 0, [0, 5, 11], 4, 16],
        ['OK renamed, ten shown', [1], 1, [], 9, 18]] as [$name, $hits, $differ, $retired, $current, $edit]) {
        $writes = [[g(-0x13a8), 4, $rosterH], [$rosterH, 4, $records], [g(-0x13ac), 4, $settingsH],
            [$settingsH, 4, $settings], [($settings + 0x20), 2, $current], [g(-0x13a4), 2, 0],
            [(DIALOG + 0xa4), 2, $edit]];
        foreach (range(0, 7) as $r) {
            $writes[] = [(g(-0xffe) + (4 * $r)), 4, ($ranks + (0x10 * $r))];
        }
        foreach (range(0, 11) as $k) {
            $writes[] = [(g(-0xf5e) + (2 * $k)), 2, ((5 * $k) + 3)];
        }
        foreach (range(0, 19) as $p) {
            $rec = ($records + (64 * $p));
            array_push($writes, [$rec, 4, (0x50000000 | ((0x41 + $p) << 16))],
                [($rec + 0x20), 2, (in_array($p, $retired, true) ? 1 : 0)], [($rec + 0x22), 2, ($p % 6)]);
            foreach (range(0, 13) as $k) {
                $writes[] = [(($rec + 0x24) + (2 * $k)), 2, ((($p * 37) + ($k * 11)) % 23)];
            }
        }
        $items = [];
        foreach (range(0, 79) as $k) {
            $items[] = (0x3000 + (4 * $k));
        }
        $specs = ['0xa97c' => ['sizes' => [4, 4, 2], 'log' => [2], 'result' => [4, [DIALOG]]],
            '0xa915' => ['sizes' => [4], 'log' => [0]],
            '0xa991' => ['sizes' => [4, 4], 'log' => [1], 'outs' => ['0' => [2, $hits]]],
            '0xa983' => ['sizes' => [4], 'log' => [0]],
            '0xa98d' => GET_DITEM + ['outs' => ['2' => [2, [0x0010]], '1' => [4, $items],
            '0' => [8, [[0x00100010, 0x00200020]]]]], '0xa98e' => SET_DITEM,
            '0xa98f' => ['sizes' => [4, 4], 'log' => [1]], '0xa990' => ['sizes' => [4, 4], 'log' => [1]],
            '0xa97e' => ['sizes' => [2, 2, 2, 4], 'log' => [0, 1, 2, 3]],
            '0xa9aa' => ['sizes' => [4], 'log' => [0]], '0xa9b0' => ['sizes' => [4], 'log' => [0]]];
        $recordChecks = [];
        foreach (range(0, 19) as $p) {
            foreach ([0, 0x20, 0x24] as $k) {
                $recordChecks[] = [(($records + (64 * $p)) + $k), 4];
            }
        }
        $out[] = ['name' => sprintf('run_duty_roster_dialog %s', $name), 'routine' => 'id04_0644',
            'segment' => 'ID04', 'address' => 0x644, 'args' => [], 'log_calls' => true, 'writes' => $writes,
            'id01' => true, 'check' => [[g(-0x13a4), 2], ...$recordChecks],
            'c_stubs' => ['0x472' => [[4], 0], '0x4a2' => [[4], 0x2ca00], '0x2fa' => [[], 0], '0x302' => [[], 0],
            '0x502' => [[], $differ], '0x50a' => [[], 0]],
            'pascal' => ['0x272' => [4, null], '0x27a' => [4, null], '0x2ea' => [8, null]], 'trap_specs' => $specs];
    }
    return $out;
}

const COLOUR_INDICES = [-0x11ae, -0x11ac, -0x118c, -0x1188, -0x118a, -0x117c, -0x117e, -0x11fa, -0x11f8];

/**
 * apply_display_palettes: select_palette_for_depth (depth A5 - 0x137a against the palette depth
 * A5 - 0x2cc: 4 / 8 SetPalette with their palette and extra entries, 1 the extras alone), then
 * rebuild_all_palette_index_maps (depth 1: the standard colour indices looked up in the eight
 * fixed colours at A5 - 0x350; with a palette depth the offscreen port A5 - 0x103a closed and
 * disposed, the device records 1..3 at A5 - 0x136e empty here), then the overlay hook A5 - 0x10a2
 * (a stub).
 */
function displayPaletteCases(): array
{
    $out = [];
    foreach ([[1, 0, 0], [2, 4, 0], [4, 0, 0x2c700], [8, 4, 0], [8, 8, 0x2c700], [4, 4, 0]] as [$depth, $before,
        $port]) {
        $writes = [[g(-0x137a), 2, $depth], [g(-0x2cc), 2, $before], [g(-0x103a), 4, $port], [g(-0x102a), 2, 1],
            [g(-0x14ae), 4, 0x2c800], [g(-0x14aa), 4, 0x2c900], [g(-0x14ca), 4, 0x2ca00], [g(-0x14a6), 4, 0],
            [g(-0x14a2), 2, 0], [g(-0x10a2), 4, HOOK]];
        foreach (range(1, 3) as $i) {
            $writes[] = [(g(-0x136e) + (0x16 * $i)), 4, 0];
        }
        foreach (COLOUR_INDICES as $a) {
            $writes[] = [g($a), 2, 0x7777];
        }
        foreach (range(0, 7) as $i) {
            $level = ($i < 4 ? [0, 0x4000, 0x8000, 0xc000][($i % 4)] : [0xc000, 0, 0x4000, 0x8000][($i % 4)]);
            array_push($writes, [(g(-0x350) + (6 * $i)), 2, $level],
                [((g(-0x350) + (6 * $i)) + 2), 2, ($level ^ (0x1100 * (int) ($i >= 6)))],
                [((g(-0x350) + (6 * $i)) + 4), 2, $level]);
        }
        $colourChecks = [];
        foreach (COLOUR_INDICES as $a) {
            $colourChecks[] = [g($a), 2];
        }
        $out[] = ['name' => sprintf('apply_display_palettes depth %s from %s port 0x%x', $depth, $before, $port),
            'routine' => 'id02_4d24', 'segment' => 'ID02', 'address' => 0x4d24, 'args' => [], 'void' => true,
            'log_calls' => true, 'writes' => $writes,
            'check' => [[g(-0x2cc), 2], [g(-0x14a6), 4], [g(-0x14a2), 2], [g(-0x102a), 2], [g(-0x103a), 4],
            ...$colourChecks], 'trap_specs' => ['0xaa95' => ['sizes' => [2, 4, 4], 'log' => [0, 1, 2]],
            '0xa87d' => ['sizes' => [4], 'log' => [0]]], 'pascal' => ['0x23a' => [4, null]],
            'code_stubs' => [sprintf('0x%x', HOOK)]];
    }
    return $out;
}

/**
 * build_protection_code_strings (C: code, code text, other, other text): the volume name
 * buffer copied into the frame (0xfe bytes), the machine fingerprint (SysEnvirons stubbed, no
 * Color QuickDraw: the screen bounds at A5 - 0x1680), the TEXT 128 pair read (GetResource answering
 * a handle to it); equal, GetVol and the name compared (JT $51a, answered by the case) and on the
 * original floppy the pair rewritten as (0, random_28bit_value from the seed A5 - 0x6c) and read
 * again; then the other text from A5 - 0xd66 when still equal, else the packed fingerprint and
 * the encoded other; the code text encoded. The string glue ($2fa, $51a, $52a) is stubbed and
 * logged with its arguments; the encoded buffers at A5 - 0x68 / - 0x54 / - 0x40 are checked.
 */
function protectionCodeCases(): array
{
    $out = [];
    [$code, $codeText, $other, $otherText, $pairH, $pair] = [0x2c400, 0x2c410, 0x2c440, 0x2c450, 0x2c500, 0x2c600];
    foreach ([['codes differ', 0x1234567, 0x0765432, 1], ['equal elsewhere', 5, 5, 1],
        ['equal on the floppy', 5, 5, 0]] as [$name, $first, $second, $floppy]) {
        $writes = [[$pairH, 4, $pair], [$pair, 4, $first], [($pair + 4), 4, $second], [$code, 4, 0], [$other, 4, 0],
            [g(-0x6c), 4, 0x13579bdf], [g(-0xd66), 4, 0x2c700], [g(-0x1680), 2, 0], [g(-0x167e), 2, 0],
            [g(-0x167c), 2, 480], [g(-0x167a), 2, 640]];
        foreach (range(0, 65) as $k) {
            $writes[] = [(g(-0x2c8) + (4 * $k)), 4, (0x48454c00 + $k)];
        }
        foreach ([-0x68, -0x54, -0x40] as $b) {
            foreach (range(0, 2) as $k) {
                $writes[] = [(g($b) + (4 * $k)), 4, 0];
            }
        }
        $specs = ['0xa9a0' => ['sizes' => [2, 4], 'log' => [0, 1], 'result' => [4, [$pairH]]],
            '0xa9a3' => ['sizes' => [4], 'log' => [0]], '0xa9aa' => ['sizes' => [4], 'log' => [0]],
            '0xa9b0' => ['sizes' => [4], 'log' => [0]]];
        $stringChecks = [];
        foreach ([-0x68, -0x54, -0x40] as $b) {
            foreach (range(0, 1) as $k) {
                $stringChecks[] = [(g($b) + (4 * $k)), 4];
            }
        }
        $out[] = ['name' => sprintf('build_protection_code_strings %s', $name), 'routine' => 'id05_03ba',
            'segment' => 'ID05', 'address' => 0x3ba, 'args' => [$code, $codeText, $other, $otherText],
            'void' => true, 'log_calls' => true, 'zero_stack' => true, 'writes' => $writes, 'trap_specs' => $specs,
            'check' => [[$code, 4], [$other, 4], [$pair, 4], [($pair + 4), 4], [g(-0x6c), 4], ...$stringChecks],
            'pascal_stubs' => ['0x1f2' => [6, 2, 0], '0x2ba' => [8, 2, 0], '0x28a' => [4, 0, 0],
            '0x282' => [4, 0, 0]],
            'c_stubs' => ['0x2fa' => [[], 0x2cb00], '0x51a' => [[4, 4], $floppy], '0x52a' => [[4, 4], 0]]];
    }
    return $out;
}

/**
 * The overlay hook 0xd23a, redraw_view_readouts: update_view_readouts_and_overlays(0)
 * (0xcfec); with the panel flag 0x20ae4 set, update_throttle_gauge (0xcb42),
 * update_radar_range_buttons (0x17a6c) and update_bomb_indicator (0xcaa6), stubbed on both sides
 * (by address here, by method in the replay), then mark_view_overlays_drawn (0xd25c, run):
 * 0x25ffc = 1 and, with the host's word +0x9e (host 0x1b5a0) set, clear_flag_00020ae4 (0x6eae).
 */
function readoutHookCases(): array
{
    $out = [];
    $host = 0x2b000;
    foreach ([[0, 0], [1, 0], [1, 1], [0, 1]] as [$flag, $line]) {
        $out[] = ['name' => sprintf('redraw_view_readouts flag %s host line %s', $flag, $line),
            'routine' => '_d23a', 'segment' => 'overlay', 'address' => 0xd23a, 'args' => [], 'void' => true,
            'image' => true, 'log_calls' => true,
            'writes' => [[0x20ae4, 2, $flag], [0x25ffc, 2, 0], [0x1b5a0, 4, $host], [($host + 0x9e), 2, $line]],
            'check' => [[0x20ae4, 2], [0x25ffc, 2]],
            'overlay_stubs' => ['0xcfec' => 1, '0xcb42' => 0, '0x17a6c' => 0, '0xcaa6' => 0]];
    }
    return $out;
}

/**
 * run_scenario_selection_dialog: the settings' scenario (+0x1e, 1 when unset, shown as 2) and
 * fuel (A5 - 0x12d2, 100 when unset, into A5 - 0x225c); GetNewDialog(0x81), JT $472, the user items,
 * the mission radios (8 at A5 - 0x2256) and bomb radios (3 at A5 - 0x2246) set; ModalDialog (the
 * filter at $112): Cancel returns 0, OK ends (confirm_end_mission answers 2 outside a mission),
 * other hits select in both groups; then the selections (GetCtlValue per radio, answered by the
 * case) and the fuel and pilot stored where they changed (A5 - 0x138a), DisposDialog, JT $4ca, the
 * game state set to the scenario, JT $4c2.
 */
function scenarioDialogCases(): array
{
    $out = [];
    [$settingsH, $settings] = [0x2c500, 0x2c600];
    [$missions, $bombs] = [g(-0x2256), g(-0x2246)];
    foreach ([['cancel', [3], [0], 3, 60, 1], ['OK unset', [1], [0, 0, 1, 1], 0, 0, 1],
        ['change all', [11, 7, 1], [0, 1, 0, 0, 0, 0, 1], 4, 75, 2],
        ['no radio on', [9, 1], array_fill(0, 11, 0), 2, 40, 1]] as [$name, $hits, $on, $scenario, $fuel, $pilot]) {
        $writes = [[g(-0x13ac), 4, $settingsH], [$settingsH, 4, $settings], [($settings + 0x1e), 2, $scenario],
            [($settings + 0x20), 2, 1], [($settings + 0x22), 2, 60], [($settings + 0x24), 2, 2],
            [g(-0x12d2), 2, $fuel], [g(-0x13a4), 2, $pilot], [g(-0x138a), 2, 0], [g(-0x12f8), 2, 1],
            [g(-0x14c4), 2, 1], [g(-0x225c), 2, 0]];
        foreach (range(0, 7) as $k) {
            $writes[] = [($missions + (2 * $k)), 2, (9 + $k)];
        }
        foreach (range(0, 2) as $k) {
            $writes[] = [($bombs + (2 * $k)), 2, (6 + $k)];
        }
        $specs = ['0xa97c' => ['sizes' => [4, 4, 2], 'log' => [2], 'result' => [4, [DIALOG]]],
            '0xa915' => ['sizes' => [4], 'log' => [0]],
            '0xa991' => ['sizes' => [4, 4], 'log' => [1], 'outs' => ['0' => [2, $hits]]],
            '0xa983' => ['sizes' => [4], 'log' => [0]],
            '0xa98d' => GET_DITEM + ['outs' => ['2' => [2, [0x0004]], '1' => [4, [0x1000, 0x2000, 0x3000]],
            '0' => [8, [[0x00100010, 0x00200020]]]]], '0xa98e' => SET_DITEM, '0xa963' => SET_CTL_VALUE,
            '0xa960' => ['sizes' => [4], 'log' => [0], 'result' => [2, $on]]];
        $out[] = ['name' => sprintf('run_scenario_selection_dialog %s', $name), 'routine' => 'id04_0c02',
            'segment' => 'ID04', 'address' => 0xc02, 'args' => [], 'd0_size' => 2, 'log_calls' => true,
            'writes' => $writes,
            'check' => [[($settings + 0x1e), 2], [($settings + 0x20), 2], [($settings + 0x22), 2],
            [($settings + 0x24), 2], [g(-0x138a), 2], [g(-0x12f8), 2], [g(-0x12d2), 2], [g(-0x225c), 2],
            [g(-0x14c4), 2]], 'c_stubs' => ['0x472' => [[4], 0], '0x4ca' => [[], 0], '0x4c2' => [[], 0]],
            'trap_specs' => $specs];
    }
    return $out;
}

/**
 * run_high_scores_dialog: GetNewDialog(0x86), JT $472, the default ring, items 8 ($142) and 10
 * ($e2), ShowWindow; ModalDialog (no filter) until OK; Erase Nonactive (item 3) asks
 * confirm_erase_high_scores (JT $47a, CautionAlert 0x104): on 2 every retired pilot (record +0x20
 * set) is reset with the roster locked, and when any was, the roster is written and item 10's box
 * invalidated in the dialog's port.
 */
function highScoresCases(): array
{
    $out = [];
    [$rosterH, $records] = [0x2cc00, 0x2d000];
    $retired = [3 => 1, 7 => 2];
    foreach ([['OK at once', [1], 1], ['erase confirmed', [3, 1], 2], ['erase refused', [3, 1], 1]] as [$name,
        $hits, $answer]) {
        $writes = [[g(-0x13a8), 4, $rosterH], [$rosterH, 4, $records], [g(-0x160c), 4, 0x2c900]];
        foreach (range(0, 19) as $pilot) {
            $rec = ($records + (64 * $pilot));
            array_push($writes, [$rec, 1, 0x41], [($rec + 0x20), 2, ($retired[$pilot] ?? 0)], [($rec + 0x22), 2, 3],
                [($rec + 0x28), 2, 9]);
        }
        $specs = ['0xa97c' => ['sizes' => [4, 4, 2], 'log' => [2], 'result' => [4, [DIALOG]]],
            '0xa915' => ['sizes' => [4], 'log' => [0]],
            '0xa991' => ['sizes' => [4, 4], 'log' => [1], 'outs' => ['0' => [2, $hits]]],
            '0xa983' => ['sizes' => [4], 'log' => [0]],
            '0xa98d' => GET_DITEM + ['outs' => ['2' => [2, [0x0000]], '1' => [4, [0x22222222]],
            '0' => [8, [[0x00100010, 0x00f000f0]]]]], '0xa98e' => SET_DITEM,
            '0xa988' => ['sizes' => [4, 2], 'log' => [1], 'result' => [2, [$answer]]],
            '0xa9aa' => ['sizes' => [4], 'log' => [0]], '0xa9b0' => ['sizes' => [4], 'log' => [0]],
            '0xa873' => ['sizes' => [4], 'log' => [0]], '0xa928' => ['sizes' => [4], 'deref' => ['0' => 2]]];
        $check = [];
        foreach ([2, 3, 7] as $p) {
            foreach ([0x20, 0x22, 0x28] as $off) {
                $check[] = [(($records + (64 * $p)) + $off), 2];
            }
        }
        foreach ([2, 3, 7] as $p) {
            $check[] = [($records + (64 * $p)), 1];
        }
        $out[] = ['name' => sprintf('run_high_scores_dialog %s', $name), 'routine' => 'id04_137a',
            'segment' => 'ID04', 'address' => 0x137a, 'args' => [], 'void' => true, 'log_calls' => true,
            'writes' => $writes, 'check' => $check, 'c_stubs' => ['0x472' => [[4], 0], '0x47a' => [[2], 0]],
            'pascal' => ['0x272' => [4, null], '0x27a' => [4, null]], 'trap_specs' => $specs];
    }
    return $out;
}

const SUMMARY_LIST = -0x21c6;

/**
 * advance_mission_summary_text (C: dialog, item word, phase word). Stage 0
 * (A5 - 0x2222) collects the outcome's messages into the list at A5 - 0x21c6 (each message pointer
 * a marker here) by the phase's low byte (1: the TickCount picks one of four), its high byte and
 * the outcome A5 - 0x12b4, then a commendation (A5 - 0x12b6: the record's +0x24 counted up, the
 * roster changed; five or more missions a promotion) and the kill report (A5 - 0x12ba), and
 * counts them (A5 - 0x2176). Stage 1 appends one per call (TEInsert of it and the newline; strlen
 * $522 stubbed; the scroll bar's maximum, value and the text scrolled to the selection, GetCtlValue
 * answered by the case), then stage 2 or the end line. Phase 3 writes its lines at once (the
 * outcome, the kill report state, the mission's own line by game state A5 - 0x12f8). Stage 2: the
 * scenario's medal (record +0x26) and item 5 redrawn (SetPort, GetDItem, InsetRect, EraseRect,
 * InvalRect), then the end or stage 3. Stage 3 with no kills left goes to stage 4 (the roster
 * written): the score (tallies +0x28 by the weights A5 - 0xf5e) against the next rank's (A5 - 0xfd6)
 * gives the end or the promotion (record +0x22, stage 5). Stage 5 appends its messages, then the
 * new rank's line (built in the frame: logged without its address) and items 15 and 9 redrawn.
 * Stage 3 reports one kind of kill per call: the line built in the frame, the tallies counted
 * (record +0x28, A5 - 0x13a2, the shown counts at *(A5 - 0x2226)), the score item's text, the
 * kind's row and the kill markers redrawn (their QuickDraw traps stubbed; the frame starts zeroed).
 */
function summaryTextCases(): array
{
    $out = [];
    [$rosterH, $records] = [0x2cc00, 0x2d000];
    $case = static function (string $name, int $stage, int $phase, int $outcome, array $extra = [], int $ticks = 0,
        int $left = 0, int $more = 0, int $commended = 0, array $raw = [], bool $frameLine = false) use (&$out,
        $rosterH, $records): void {
        $writes = [[g(-0x2222), 2, $stage], [g(-0x12b4), 2, $outcome], [g(-0x13a8), 4, $rosterH],
            [$rosterH, 4, $records], [g(-0x13a4), 2, 2], [g(-0x1002), 2, 7], [g(-0x223a), 4, 0x2cb00],
            [g(-0x2176), 2, $left], [g(-0x2228), 2, $more], [g(-0x21ca), 4, g(SUMMARY_LIST)],
            [(($records + 128) + 0x24), 2, $commended], [g(-0x12b6), 2, 0], [g(-0x12ba), 2, 0], [g(-0x14c0), 2, 1],
            [g(-0x14c4), 2, 0], [g(-0x12b2), 2, 0]];
        $te = 0x2e000;
        array_push($writes, [0x2cb00, 4, $te], [$te, 2, 0], [($te + 8), 2, 0], [($te + 0x18), 2, 12],
            [($te + 0x20), 2, 100], [($te + 0x5e), 2, 20], [g(-0x2236), 4, 0x2ca80], [g(-0x2232), 2, 10]);
        foreach (range(0, 20) as $k) {
            $writes[] = [(($te + 0x60) + (2 * $k)), 2, (10 * $k)];
        }
        foreach ([...range(-0x221e, -0x21cb, 4), ...range(-0xeea, -0xe5f, 4)] as $o) {
            $writes[] = [g($o), 4, (0x00300000 + ($o & 0xffff))];
        }
        foreach (range(0, 15) as $k) {
            $writes[] = [(g(SUMMARY_LIST) + (4 * $k)), 4, ($stage === 1 ? (0x00400000 + $k) : 0)];
        }
        array_push($writes, [g(-0x12f8), 2, 4], [g(-0x160c), 4, 0x2c700], [(($records + 128) + 0x22), 2, 1],
            [(($records + 128) + 0x26), 2, 0]);
        foreach (range(0, 9) as $k) {
            $writes[] = [(g(-0x12ce) + (2 * $k)), 2, 0];
        }
        foreach (range(0, 11) as $k) {
            $writes[] = [((($records + 128) + 0x28) + (2 * $k)), 2, 0];
        }
        foreach (range(0, 11) as $k) {
            $writes[] = [(g(-0xf5e) + (2 * $k)), 2, ($k === 0 ? 1 : 0)];
        }
        foreach ([0, 100, 500, 1000, 5000, 10000, 50000, 0x7fffffff] as $k => $v) {
            $writes[] = [(g(-0xfd6) + (4 * $k)), 4, $v];
        }
        foreach (range(0, 7) as $r) {
            $writes[] = [(g(-0xffe) + (4 * $r)), 4, (0x2c300 + (0x10 * $r))];
        }
        foreach ($extra as [$o, $v]) {
            $writes[] = [g($o), (!in_array($o, [-0x21ca], true) ? 2 : 4), $v];
        }
        foreach ($raw as $w) {
            $writes[] = $w;
        }
        array_push($writes, [(0x2c700 + 0x44), 2, 3], [0x2c710, 4, 0], [0x2c714, 4, 0x01e00280],
            [g(-0x2226), 4, 0x2ce00], [g(-0xe5e), 4, 0x2ce80]);
        foreach (range(0, 9) as $k) {
            $writes[] = [(0x2ce00 + (2 * $k)), 2, $k];
        }
        foreach (range(0, 9) as $k) {
            $writes[] = [(g(-0x13a2) + (2 * $k)), 2, (2 * $k)];
        }
        foreach (range(0, 9) as $k) {
            $writes[] = [(g(-0xf86) + (4 * $k)), 4, (0x2cf00 + (0x10 * $k))];
        }
        $check = [];
        foreach (range(0, 9) as $k) {
            $check[] = [(g(-0x12ce) + (2 * $k)), 2];
        }
        foreach (range(0, 9) as $k) {
            $check[] = [(g(-0x13a2) + (2 * $k)), 2];
        }
        foreach (range(0, 9) as $k) {
            $check[] = [(0x2ce00 + (2 * $k)), 2];
        }
        foreach (range(0, 9) as $k) {
            $check[] = [((($records + 128) + 0x28) + (2 * $k)), 2];
        }
        foreach (range(0, 15) as $k) {
            $check[] = [g(SUMMARY_LIST) + 4 * $k, 4];
        }
        foreach ([-0x2222, -0x2176, -0x12b4, -0x14c4, -0x12b6, -0x12ba] as $o) {
            $check[] = [g($o), 2];
        }
        array_push($check,
            [g(-0x21ca), 4], [(($records + 128) + 0x24), 2], [(($records + 128) + 0x22), 2],
            [(($records + 128) + 0x26), 2]);
        $out[] = ['name' => sprintf('advance_mission_summary_text %s', $name), 'routine' => 'id04_21d6',
            'segment' => 'ID04', 'address' => 0x21d6, 'args' => [DIALOG, 8, $phase], 'arg_sizes' => [4, 2, 2],
            'd0_size' => 2, 'log_calls' => true, 'id01' => true, 'writes' => $writes, 'check' => $check,
            'trap_specs' => ['0xa975' => ['sizes' => [], 'result' => [4, [$ticks]]],
            '0xa9de' => ['sizes' => [4, 4, 4], 'log' => ($frameLine ? [0, 1] : [0, 1, 2])],
            '0xa873' => ['sizes' => [4], 'log' => [0]],
            '0xa98d' => GET_DITEM + ['outs' => ['0' => [8, [[0x00400100, 0x008001a0]]]]],
            '0xa8a9' => ['sizes' => [2, 2, 4], 'log' => [0, 1], 'deref' => ['2' => 2]],
            '0xa8a3' => ['sizes' => [4], 'deref' => ['0' => 2]],
            '0xa928' => ['sizes' => [4], 'deref' => ['0' => 2]], '0xa98f' => ['sizes' => [4, 4], 'log' => [0, 1]],
            '0xa87b' => ['sizes' => [4], 'deref' => ['0' => 2]], '0xa88b' => ['sizes' => [4]],
            '0xa893' => ['sizes' => [2, 2], 'log' => [0, 1]], '0xa887' => ['sizes' => [2], 'log' => [0]],
            '0xa884' => ['sizes' => [4]], '0xa88c' => ['sizes' => [4], 'result' => [2, [30]]],
            '0xa89b' => ['sizes' => [2, 2], 'log' => [0, 1]], '0xa8a1' => ['sizes' => [4], 'deref' => ['0' => 2]],
            '0xa8a8' => ['sizes' => [2, 2, 4], 'log' => [0, 1], 'deref' => ['2' => 2]],
            '0xaa14' => ['sizes' => [4], 'deref' => ['0' => 1]],
            '0xa8b8' => ['sizes' => [4], 'deref' => ['0' => 2]], '0xa862' => ['sizes' => [4], 'log' => [0]],
            '0xa9aa' => ['sizes' => [4], 'log' => [0]], '0xa999' => ['sizes' => [2], 'log' => [0]],
            '0xa965' => ['sizes' => [2, 4], 'log' => [0, 1]],
            '0xa960' => ['sizes' => [4], 'log' => [0], 'result' => [2, [0, 0, 3]]],
            '0xa963' => ['sizes' => [2, 4], 'log' => [0, 1]],
            '0xa9dd' => ['sizes' => [4, 2, 2], 'log' => [0, 1, 2]]], 'zero_stack' => true,
            'c_stubs' => ['0x522' => [($frameLine ? [] : [4]), 5], '0x2fa' => [[4], 0],
            '0x302' => [($frameLine ? [] : [4]), 0], '0x4a2' => [[4], 0x2cd00], '0x52a' => [[], 0],
            '0x512' => [[], 0]]];
    };
    foreach ([[1, 1, 0], [1, 0, 4], [1, 0, 13], [0, 0, 0]] as [$outcome, $more, $ticks]) {
        $case(sprintf('phase 1 outcome %s %s ticks %s', $outcome, $more, $ticks), 0, 1, $outcome,
            [[-0x12b2, $more]], $ticks);
    }
    foreach ([6, 7] as $low) {
        foreach ([0, 1, 2] as $high) {
            foreach ([0, 1, 3, 4] as $outcome) {
                $case(sprintf('phase %s high %s outcome %s', $low, $high, $outcome), 0, (($high << 8) | $low),
                    $outcome);
            }
        }
    }
    foreach ([8, 9, 10] as $low) {
        foreach ([0, 1, 2] as $high) {
            foreach ([0, 3, 5] as $outcome) {
                $case(sprintf('phase %s high %s outcome %s', $low, $high, $outcome), 0, (($high << 8) | $low),
                    $outcome);
            }
        }
    }
    $case('phase 2 (none)', 0, 2, 0);
    foreach ([[1, 0], [3, 1], [4, 2], [5, 2]] as [$missions, $commended]) {
        $case(sprintf('commendation %s after %s', $missions, $commended), 0, 6, 0, [[-0x12b6, $missions]],
            commended: $commended);
    }
    foreach ([1, 0, -1] as $report) {
        $case(sprintf('kill report %s', $report), 0, 7, 0, [[-0x14c0, 0], [-0x12ba, ($report & 0xffff)]]);
    }
    $case('stage 1 next line', 1, 1, 0, left: 3);
    $case('stage 1 to the pilot', 1, 1, 0, left: 0, more: 0xffff);
    $case('stage 1 the end', 1, 1, 0, left: 0, more: 0);
    $kills = [[(g(-0x12ce) + 4), 2, 2]];
    $case('phase 3 outcome 1', 0, 3, 1);
    $case('phase 3 kills', 0, 3, 0, raw: $kills);
    $case('phase 3 kill report 2', 0, 3, 0, [[-0x14c0, 0], [-0x12ba, 3]]);
    foreach ([5, 6, 7, 8, 9] as $state) {
        $case(sprintf('phase 3 failed in state %s', $state), 0, 3, 0,
            [[-0x14c0, 0], [-0x12ba, 0xffff], [-0x12f8, $state]]);
    }
    $case('phase 3 report -2', 0, 3, 0, [[-0x14c0, 0], [-0x12ba, 0xfffe]]);
    foreach ([4, 5, 9] as $state) {
        $case(sprintf('stage 2 medal in state %s', $state), 2, 1, 0, [[-0x12f8, $state]]);
    }
    $case('stage 2 outcome 1, kills', 2, 1, 1, raw: $kills);
    $case('stage 2 phase 6', 2, 6, 0);
    foreach ([0, 10] as $at) {
        $case(sprintf('stage 3 none left from %s, below the next rank', $at), 3, 1, 0, left: $at);
    }
    foreach ([[499, 0], [500, 0], [600, 1], [20000, 0], [0x7fff, 1]] as [$score, $outcome]) {
        $case(sprintf('stage 4 score %s outcome %s', $score, $outcome), 4, 1, $outcome,
            raw: [[(($records + 128) + 0x28), 2, $score]]);
    }
    foreach ([['one of kind 0', [0 => 1], 0, [0, 0]], ['kind 3 after none', [3 => 2], 0, [5, 4]],
        ['kind 2 (no row)', [2 => 3, 6 => 1], 1, [20, 9]], ['kind 9', [9 => 7], 4, [1, 1]]] as [$name, $counts, $at,
        $tallies]) {
        $raw = [];
        foreach ($counts as $k => $n) {
            $raw[] = [(g(-0x12ce) + (2 * $k)), 2, $n];
        }
        array_push($raw, [(($records + 128) + 0x28), 2, $tallies[0]], [(($records + 128) + 0x2a), 2, $tallies[1]]);
        $case(sprintf('stage 3 kills %s', $name), 3, 1, 0, left: $at, raw: $raw, frameLine: true);
    }
    $case('stage 5 next message', 5, 1, 0, left: 2);
    foreach ([0, 1] as $outcome) {
        $case(sprintf('stage 5 the new rank outcome %s', $outcome), 5, 1, $outcome, left: 0, frameLine: true);
    }
    return $out;
}

/**
 * mission_summary_filter_proc (Pascal: dialog, event, VAR item): Return / Enter give the default
 * item (A5 - 0x225e) once the text is done (A5 - 0x2230 clear); a click goes to the click handler
 * (0x1752, here hitting nothing); an update to JT $492; then the timer: |TickCount - A5 - 0x222c|
 * (JT $4da, stubbed) below the step delay A5 - 0x2230 returns false (the text step 0x21d6 is not
 * reached here).
 */
function summaryFilterCases(): array
{
    $out = [];
    [$event, $itemHit] = [0x2c800, 0x2c8f0];
    foreach ([['Return when done', 3, 0x0d, 0], ['Enter when done', 3, 0x03, 0],
        ['Return while stepping', 3, 0x0d, 100], ['a click', 1, 0, 100], ['an update', 6, 0, 100],
        ['another key', 3, 0x41, 100]] as [$name, $what, $message, $delay]) {
        $writes = [[$event, 2, $what], [($event + 2), 4, $message], [($event + 0xa), 4, 0x00500060],
            [$itemHit, 2, 0], [g(-0x225e), 2, 3], [g(-0x2230), 4, $delay], [g(-0x222c), 4, 990],
            [g(-0x2236), 4, 0x2c700]];
        $specs = ['0xa975' => ['sizes' => [], 'result' => [4, [1000]]],
            '0xa874' => ['sizes' => [4], 'outs' => ['0' => [4, [0x2c900]]]],
            '0xa873' => ['sizes' => [4], 'log' => [0]], '0xa871' => ['sizes' => [4], 'deref' => ['0' => 1]],
            '0xa96c' => ['sizes' => [4, 4, 4], 'log' => [1, 2], 'outs' => ['0' => [4, [0]]], 'result' => [2, [0]]]];
        $out[] = ['name' => sprintf('mission_summary_filter_proc %s', $name), 'routine' => 'id04_2104',
            'segment' => 'ID04', 'address' => 0x2104, 'args' => [DIALOG, $event, $itemHit],
            'arg_sizes' => [4, 4, 4], 'pascal_call' => true, 'd0_size' => 1, 'log_calls' => true, 'id01' => true,
            'writes' => $writes, 'check' => [[$itemHit, 2]],
            'c_stubs' => ['0x492' => [[4], 0], '0x4da' => [[4], 10]], 'trap_specs' => $specs];
    }
    return $out;
}

function cases(): iterable
{
    yield from strlenCases();
    yield from strncmpCases();
    yield from groundZoneCases();
    yield from gateCases();
    yield from greyMapCases();
    yield from eraseHookCases();
    yield from sessionCases();
    yield from settingsSaveCases();
    yield from screenGlobalsCases();
    yield from carrierCases();
    yield from serviceTableCases();
    yield from panelReleaseCases();
    yield from storeFailureCases();
    yield from sessionHookCases();
    yield from dialogItemCases();
    yield from clickCases();
    yield from quitCases();
    yield from rankInsigniaCases();
    yield from mapDialogCases();
    yield from refuelCases();
    yield from highScoresCases();
    yield from summaryFilterCases();
    yield from renderBuffersCases();
    yield from missionAwardsCases();
    yield from mapTrackerCases();
    yield from scenarioDialogCases();
    yield from dutyRosterCases();
    yield from displayPaletteCases();
    yield from protectionCodeCases();
    yield from summaryTextCases();
    yield from readoutHookCases();
}

function build(string $root): array
{
    $code = "$root/sources/resedit-1-0-3/CODE";
    $overlay = "$root/godot/original/mac/data/scenery/Pacific Conflict";
    $recorded = [];
    foreach (cases() as $case) {
        $recorded[] = recordRuntimeCase($code, $case, $overlay);
    }

    // Keep the historical generator path in the reference fixture.
    return ['source' => 'tools/runtime/gen_runtime_cases.py', 'cases' => $recorded];
}

if (realpath($argv[0] ?? '') === __FILE__) {
    try {
        $root = dirname(__DIR__, 2);
        exit(\writeLeyteResult($root, 'godot/tests/original/mac/fixtures/unexported_cases.json', build($root),
            'Original runtime routine cases', in_array('--check', $argv, true)));
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        exit(1);
    }
}
