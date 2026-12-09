<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_fixture_layout.php';

const MEMORY_FIXTURE_SIZE = 0x60000;
const MEMORY_SOUND = 0x15000;
const MEMORY_HANDLE = 0x15100;
const MEMORY_BLOCK = 0x15200;
const MEMORY_DIALOG = 0x15400;
const MEMORY_ALERT_HANDLE = 0x15500;
const MEMORY_ALERT_RECT = 0x15510;
const MEMORY_LOGS = 0x40000;
const MEMORY_LOG_STRIDE = 0x400;

function id02MemoryStubs(): array
{
    return [
        ['jt', 0x23a, [4], true, 0], ['jt', 0x252, [4], true, 4], ['jt', 0x29a, [], true, 2],
        ['jt', 0x26a, [4, 4], true, 0], ['jt', 0x272, [4], true, 0], ['jt', 0x27a, [4], true, 0],
        ['jt', 0x282, [4], true, 0], ['jt', 0x28a, [4], true, 0],
        ['jt', 0x212, [], true, 4], ['jt', 0x21a, [4], true, 4, [0 => 0]], ['jt', 0x262, [4], true, 4],
        ['jt', 0x302, [4], false, 0], ['jt', 0x2fa, [4], false, 0], ['jt', 0x1ca, [2, 2, 2], false, 0],
        ['trap', 0xa9f4, [], true, 0], ['trap', 0xa801, [1, 4], true, 2], ['trap', 0xa98b, [4, 4, 4, 4], true, 0, [2 => 'pstr']],
        ['trap', 0xa9a0, [2, 4], true, 4], ['trap', 0xa8a7, [2, 2, 2, 2, 4], true, 0], ['trap', 0xa988, [4, 2], true, 2],
        ['trap', 0xa9a1, [4, 4], true, 4, [], [...array_fill(0, 10, MEMORY_SOUND), 0, MEMORY_SOUND]],
        ['trap', 0xa9a3, [4], true, 0], ['trap', 0xa9a6, [4], true, 2], ['trap', 0xa9a7, [2, 4], true, 0],
        ['trap', 0xa9aa, [4], true, 0], ['trap', 0xa97c, [4, 4, 2], true, 4], ['trap', 0xa915, [4], true, 0],
        ['trap', 0xa981, [4], true, 0], ['trap', 0xa983, [4], true, 0], ['trap', 0xa974, [], true, 2, [], [0, 0x100, 0x100, 0]],
        ['trap', 0xa91b, [1, 2, 2, 4], true, 0], ['trap', 0xa8d8, [], true, 4], ['trap', 0xa87a, [4], true, 0],
        ['trap', 0xa879, [4], true, 0], ['trap', 0xa8a2, [4], true, 0, [0 => 2]], ['trap', 0xa8cb, [], true, 4],
        ['trap', 0xa893, [2, 2], true, 0], ['trap', 0xa891, [2, 2], true, 0], ['trap', 0xa8cc, [], true, 0],
        ['trap', 0xa8c7, [4], true, 0], ['trap', 0xa8cd, [4], true, 0], ['trap', 0xa89d, [4], true, 0], ['trap', 0xa8d9, [4], true, 0],
    ];
}

function id02MemoryBaseWrites(array $logs, array $result): array
{
    $a5 = SEGMENT_A5;
    $dialog = MEMORY_DIALOG;
    $alert = MEMORY_ALERT_RECT;

    return [
        ...id02BaseWrites(),
        ...clearedFixtureBuffers([MEMORY_LOGS => MEMORY_LOG_STRIDE * count($logs), 0x15000 => 0x1000]),
        [$result['jt'][0x252], 4, MEMORY_HANDLE], [$result['jt'][0x212], 4, 0x100000], [$result['jt'][0x21a], 4, 0x200000],
        [$result['jt'][0x262], 4, MEMORY_SOUND], [$result['jt'][0x1ca], 4, 0x5a5a1234], [$result['trap'][0xa9a0], 4, MEMORY_ALERT_HANDLE],
        [$result['trap'][0xa97c], 4, $dialog], [$result['trap'][0xa8d8], 4, 0x15800], [$result['trap'][0xa8cb], 4, 0x15900],
        [$result['trap'][0xa9a6], 4, 4], [MEMORY_ALERT_HANDLE, 4, $alert], [$alert, 2, 40], [$alert + 2, 2, 60],
        [$alert + 4, 2, 200], [$alert + 6, 2, 420], [MEMORY_HANDLE, 4, MEMORY_BLOCK],
        [$a5 - 0x1680, 2, 0], [$a5 - 0x167e, 2, 0], [$a5 - 0x167c, 2, 768], [$a5 - 0x167a, 2, 1024], [0xbaa, 2, 20],
        [$dialog + 0x10, 2, 0x28], [$dialog + 0x12, 2, 0x10], [$dialog + 0x14, 2, 0xc8], [$dialog + 0x16, 2, 0x190],
        [$a5 - 0x1006, 4, 0x15300], [$a5 - 0xdd2, 4, ID02_DATA], [$a5 - 0xd12, 2, 0], [$a5 - 0x356, 4, 0x15600],
        [$a5 - 0xc36, 4, 0x339a8], [$a5 - 0x13b6, 4, 0x15700], [$a5 - 0x1202, 2, 16], [$a5 - 0x1200, 2, 30],
        [$a5 - 0x11fe, 2, 200], [$a5 - 0x11fc, 2, 320], [$a5 - 0x137a, 2, 8],
        ...clearedFixtureBuffers([$a5 - 0xd62 => 4 * 20]),
        ...segmentByteWrites(MEMORY_BLOCK, str_repeat("\xaa", 0x40)), ...segmentByteWrites(ID02_DATA, "No memory\0"),
    ];
}
