<?php

declare(strict_types=1);

namespace Fury\Port68k;

use Random\IntervalBoundary;
use Random\Randomizer;

/** Synthetic inputs used to exercise routines outside the paths reached during a replay. */
final class NativeCheckFixtures
{
    public const FUZZ = [
        0x1269c4 => [[A5 - 0x102, 4], [A5 - 0xFE, 4]],
        0x180870 => [[A5 - 0x51BC, 2], [A5 - 0x51BA, 2], [A5 - 0x542A, 2], [A5 - 0x5428, 2], [A5 - 0x5408, 2], [A5 - 0x544A, 2], [A5 - 0x3B25, 1]],
        0x1814b6 => [[A5 - 0x51BC, 2], [A5 - 0x51BA, 2], [A5 - 0x542A, 2], [A5 - 0x5428, 2]],
        0x1815ae => [[A5 - 0x51BC, 2], [A5 - 0x51BA, 2], [A5 - 0x542A, 2], [A5 - 0x5428, 2]],
        0x183f46 => [[A5 - 0x51BC, 2], [A5 - 0x51BA, 2], [A5 - 0x542A, 2], [A5 - 0x5428, 2]],
        0x125726 => [[A5 - 0x51BC, 2], [A5 - 0x51BA, 2], [A5 - 0x542A, 2], [A5 - 0x5428, 2]],
        0x1257fa => [[A5 - 0x51BC, 2], [A5 - 0x51BA, 2], [A5 - 0x542A, 2], [A5 - 0x5428, 2]],
        0x1258ce => [[A5 - 0x51BC, 2], [A5 - 0x51BA, 2], [A5 - 0x542A, 2], [A5 - 0x5428, 2]],
        0x181490 => [[A5 - 0x51BC, 2], [A5 - 0x51BA, 2], [A5 - 0x542A, 2], [A5 - 0x5428, 2]],
        0x141114 => [[A5 - 0x5C00 + 1, 1], [A5 - 0x5C00 + 2, 2], [A5 - 0x5C00 + 5, 1], [A5 - 0x5C00 + 12, 5]],
        0x122b88 => [[A5 - 0x6F5E, 4]],
        0x140960 => [[A5 - 0x5B7E, 4], [A5 - 0x5B78, 4], [A5 - 0x5B6F, 1]],
        0x140c76 => [[A5 - 0x5B8E, 4], [A5 - 0x5B8E + 18, 2], [A5 - 0x5BE6, 2]],
        0x140aae => [[A5 - 0x5B7E, 2], [A5 - 0x5B74, 2]],
    ];

    public const FUZZ_SETUP = [
        0x1764ee => 'particles',
        0x1765fe => 'particles',
        0x183c62 => 'sparks',
        0x183bc6 => 'sparks',
    ];

    public const DIRECT = [
        0x1522ae => 'pieces',
        0x15233e => 'pieces',
        0x1770fc => 'span',
        0x1771aa => 'span',
        0x122b3a => 'angle',
        0x122b60 => 'angle',
        0x122b88 => 'seed',
        0x176fd8 => 'span',
        0x177062 => 'span',
        0x176b8c => 'queue',
        0x176ba6 => 'queue',
        0x184068 => 'nearObject',
        0x175474 => 'line',
        0x15371e => 'block',
        0x1252e6 => 'hudPiece',
        0x173194 => 'world',
        0x190b6c => 'icons',
        0x1820ce => 'fileObjects',
        0x1748b8 => 'rope',
        0x173fd2 => 'anchors',
        0x152f92 => 'pointsStep',
        0x171fd2 => 'tinyFrame',
        0x172e84 => 'tinyTurn',
        0x172f50 => 'tinyTurn',
        0x1720ce => 'tinyFrame',
        0x1723ec => 'tinyFrame',
        0x171eaa => 'tinyIdle',
        0x14040a => 'song',
        0x152392 => 'tinyPieces',
        0x1841b6 => 'ride',
        0x176e36 => 'fills',
        0x1279b6 => 'picture',
        0x184e4e => 'push',
        0x177266 => 'fillRects',
        0x1534c8 => 'tile',
        0x1535a6 => 'tile',
        0x15263e => 'pieces',
        0x176d3c => 'findRun',
        0x140c76 => 'vslide',
        0x173660 => 'point',
        0x153872 => 'tileBoth',
        0x190a84 => 'iconArea',
        0x184aa4 => 'objectStep',
        0x1750a2 => 'ropeRecords',
        0x154392 => 'text',
        0x141270 => 'voiceRecord',
        0x141354 => 'voiceRecord',
        0x18334a => 'sideObject',
        0x1833ea => 'sideObject',
        0x131a2a => 'password',
        0x181e6c => 'mask',
        0x1721ca => 'tinyFrame',
        0x172282 => 'tinyFrame',
        0x17233a => 'tinyFrame',
        0x14088e => 'portamento',
        0x1521ae => 'piecesFall',
        0x126406 => 'bounce',
        0x153448 => 'skyBlock',
        0x180b3a => 'shadowPoint',
        0x151c1a => 'pieces',
        0x1531a0 => 'blend',
        0x1411c4 => 'sampleVolume',
        0x183a20 => 'sparkSpawn',
        0x130e2e => 'levelBytes',
        0x1520c6 => 'pieces',
        0x1724bc => 'tinyFlags',
        0x172552 => 'tinyFlags',
        0x172634 => 'tinyFlags',
        0x17258e => 'tinyFlags',
        0x17271a => 'tinyFlags',
        0x17276a => 'tinyFlags',
        0x1727ba => 'tinyFlags',
        0x17280a => 'tinyFlags',
        0x17285a => 'tinyFlags',
        0x1728aa => 'tinyFlags',
        0x1729f4 => 'tinyFlags',
        0x172670 => 'tinyFlags',
        0x1728fa => 'tinyFlags',
        0x172a44 => 'tinyFlags',
        0x172ae4 => 'tinyFlags',
        0x172b34 => 'tinyFlags',
        0x172b84 => 'tinyFlags',
        0x172bd4 => 'tinyFlags',
        0x172c84 => 'tinyFlags',
        0x172cd4 => 'tinyFlags',
        0x172d18 => 'tinyFlags',
        0x172d5c => 'tinyFlags',
        0x172e0a => 'tinyFlags',
    ];

    public const PROVOKE = [
        0x152f02 => 'points',
    ];

    public const BUDGET = [
        0x184e4e => [0x184fd0, 3000],
        0x184aa4 => [0x184fd0, 6000],
    ];

    /**
     * Four particles (A5-0x2892, 16 bytes) with random places (half pixels within the level),
     * previous places and states 0..2; the list's end pointer set after them.
     */
    public static function particles(Cpu68k $c, Randomizer $rng): void
    {
        [$start, $w, $h] = [(A5 - 0x2892), $c->r16((A5 - 0x5452)), $c->r16((A5 - 0x5450))];
        $c->w32((A5 - 0x2752), ($start + (16 * 4)));
        for ($k = 0; $k < 4; ++$k) {
            $e = ($start + (16 * $k));
            foreach ([[0, ((2 * $w) + 8)], [2, ((2 * $h) + 8)], [4, ((2 * $w) + 8)], [6, ((2 * $h) + 8)]] as [$off, $lim]) {
                $c->w16(($e + $off), $rng->getInt(0, $lim - 1));
            }
            $c->w16(($e + 14), self::choose($rng, [0, 1, 1, 2]));
        }
    }

    /**
     * Four sparks (A5-0x5302, 12 bytes): places in quarter pixels within the level, lives 0, 1..5
     * or -1; the list's end pointer set after them.
     */
    public static function sparks(Cpu68k $c, Randomizer $rng): void
    {
        [$start, $w, $h] = [(A5 - 0x5302), $c->r16((A5 - 0x5452)), $c->r16((A5 - 0x5450))];
        $c->w32((A5 - 0x545A), ($start + (12 * 4)));
        for ($k = 0; $k < 4; ++$k) {
            $e = ($start + (12 * $k));
            foreach ([[0, (4 * $w)], [2, (4 * $h)], [4, (4 * $w)], [6, (4 * $h)]] as [$off, $lim]) {
                $c->w16(($e + $off), $rng->getInt(0, $lim - 1));
            }
            $c->w16(($e + 8), self::choose($rng, [0, 1, 3, 5, 0xFFFF]));
        }
    }

    /**
     * Three flying points (A5-0x40EE, 14 bytes: x, y, speed x, speed y, a live byte at +8) placed
     * within the level with small speeds; the list's end pointer (A5-0x413C) after them.
     */
    public static function points(Cpu68k $c, Randomizer $rng): void
    {
        [$start, $w, $h] = [(A5 - 0x40EE), $c->r16((A5 - 0x5452)), $c->r16((A5 - 0x5450))];
        $c->w32((A5 - 0x413C), ($start + (14 * 3)));
        for ($k = 0; $k < 3; ++$k) {
            $e = ($start + (14 * $k));
            $c->w16($e, $rng->getInt(8, ($w - 8) - 1));
            $c->w16(($e + 2), $rng->getInt(8, ($h - 8) - 1));
            $c->w16(($e + 4), ($rng->getInt(-3, 4 - 1) & 0xFFFF));
            $c->w16(($e + 6), ($rng->getInt(-3, 4 - 1) & 0xFFFF));
            $c->w8(($e + 8), self::choose($rng, [0, 1, 1]));
            if ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.2) {
                $c->w16((A5 - 0x53F6), self::choose($rng, [0, 1, 0x8000]));
            }
        }
    }

    /**
     * 1..20 pieces laid out in their list (A5-0x4144 ->, 10 bytes; states 0..2 at +9, places
     * around the level's edges too), their speed pairs (A5-0x4154 -> + 354), the count, the end
     * and the every-other-call toggle (A5-0x3ebe) random; nothing when the lists are not there.
     */
    public static function pieces(Cpu68k $c, Randomizer $rng): bool
    {
        [$start, $speeds] = [$c->r32((A5 - 0x4144)), $c->r32((A5 - 0x4154))];
        if (!$start || !$speeds) {
            return false;
        }
        [$w, $h, $n] = [$c->r16((A5 - 0x5452)), $c->r16((A5 - 0x5450)), $rng->getInt(1, 21 - 1)];
        $dead = ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.3);
        $c->w32((A5 - 0x4140), ($start + (10 * $n)));
        $c->w16((A5 - 0x4114), $n);
        $c->w16((A5 - 0x3EBE), self::choose($rng, [0, 0xFFFF, 1]));
        for ($k = 0; $k < $n; ++$k) {
            $e = ($start + (10 * $k));
            $c->w16($e, $rng->getInt(0, ($w + 4) - 1));
            $c->w16(($e + 2), $rng->getInt(0, ($h + 4) - 1));
            $c->w8(($e + 9), ($dead ? 0 : self::choose($rng, [0, 0, 1, 2])));
            $c->w16(($e + 4), $rng->getInt(0, $w - 1));
            $c->w16(($e + 6), $rng->getInt(0, $h - 1));
            $c->w8((($speeds + 354) + (2 * $k)), $rng->getInt(0, 256 - 1));
            $c->w8((($speeds + 355) + (2 * $k)), $rng->getInt(0, 256 - 1));
        }
        return true;
    }

    /**
     * A span (+0 first x, +4 last x; laid out below the stack, A0 at it) of up to 48 pixels on a
     * random row (A5-0x5436); the level's colours map + 25428 / 25429 and the row's colour
     * (A5-0x4628 [row]) taken from the shown bitmap's pixels there, so that some match.
     */
    public static function span(Cpu68k $c, Randomizer $rng): bool
    {
        if ($c->r16((A5 - 0x51AA)) !== 8) {
            return false;
        }
        [$w, $h] = [$c->r16((A5 - 0x5452)), $c->r16((A5 - 0x5450))];
        [$y, $first] = [$rng->getInt(0, $h - 1), $rng->getInt(0, $w - 1)];
        $last = min(($w - 1), ($first + $rng->getInt(0, 48 - 1)));
        $rec = (($c->a[7] - 0x100) & 0xFFFFFFFF);
        $c->w16($rec, $first);
        $c->w16(($rec + 4), $last);
        $c->a[0] = $rec;
        $c->w16((A5 - 0x5436), $y);
        $row = $c->r32(((A5 - 0x1A96) + (4 * $y)));
        $pick = static fn (): int => (($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.8) ? $c->r8(($row + $rng->getInt($first, ($last + 1) - 1))) : $rng->getInt(0, 256 - 1));
        $m = $c->r32((A5 - 0x5456));
        $c->w8(($m + 25428), $pick());
        $c->w8(($m + 25429), $pick());
        $c->w8(((A5 - 0x4628) + $y), $rng->getInt(0, 256 - 1));
        return true;
    }

    /**
     * D0 a random word: angles in and far out of 0..719 (both normalising loops).
     */
    public static function angle(Cpu68k $c, Randomizer $rng): bool
    {
        $c->d[0] = (($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.3) ? $rng->getInt(0, (1 << 32) - 1) : (($c->d[0] & 0xFFFF0000) | ($rng->getInt(-1500, 1500 - 1) & 0xFFFF)));
        return true;
    }

    /**
     * The random seed (A5-0x6f5e) random, 0 now and then (its 12345678).
     */
    public static function seed(Cpu68k $c, Randomizer $rng): bool
    {
        $c->w32((A5 - 0x6F5E), (($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.1) ? 0 : $rng->getInt(0, (1 << 32) - 1)));
        return true;
    }

    /**
     * The span queue (A5-0x5252, 10 bytes) with 0..5 taken entries then a free one (+8 = 0xffff),
     * A0 at a random 6-byte span laid out below the stack.
     */
    public static function queue(Cpu68k $c, Randomizer $rng): bool
    {
        [$q, $n] = [(A5 - 0x5252), $rng->getInt(0, 6 - 1)];
        for ($k = 0; $k < $n; ++$k) {
            $c->w16((($q + (10 * $k)) + 8), self::choose($rng, [0, 1]));
        }
        $c->w16((($q + (10 * $n)) + 8), 0xFFFF);
        $rec = (($c->a[7] - 0x100) & 0xFFFFFFFF);
        $bytes = $rng->getBytes(6);
        $c->mem = substr_replace($c->mem, $bytes, $rec, strlen($bytes));
        $c->a[0] = $rec;
        return true;
    }

    /**
     * The point (A5-0x5438 / -0x5436) near one of the level's ten objects (map + 8318, 0x698
     * bytes; its place +72 / +74, -8..+48 of it), the object's state 0..4 now and then.
     */
    public static function nearObject(Cpu68k $c, Randomizer $rng): bool
    {
        $m = $c->r32((A5 - 0x5456));
        $o = (($m + 8318) + (0x698 * $rng->getInt(0, 10 - 1)));
        if ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.3) {
            $c->w8(($o + 12), $rng->getInt(0, 5 - 1));
        }
        $c->w16((A5 - 0x5438), (($c->r16(($o + 72)) + $rng->getInt(-8, 48 - 1)) & 0xFFFF));
        $c->w16((A5 - 0x5436), (($c->r16(($o + 74)) + $rng->getInt(-8, 48 - 1)) & 0xFFFF));
        return true;
    }

    private static function lineEnds(int $x, int $y, int $x1, int $y1, int $most = 120): bool
    {
        [$sx, $sy, $dx, $dy] = [(($x1 >= $x) ? 1 : -1), (($y1 >= $y) ? 1 : -1), abs(($x1 - $x)), abs(($y1 - $y))];
        $err = ($dy ? 0 : -1);
        for ($iteration = 0; $iteration < ($most + 1); ++$iteration) {
            if ([$x, $y] === [$x1, $y1]) {
                return true;
            }
            if ($err < 0) {
                $err += $dy;
                $x += $sx;
            } else {
                $err -= $dx;
                $y += $sy;
            }
        }
        return false;
    }

    /**
     * D0-D3 two random points within 30 pixels of each other each way (a step moves x or y: up to
     * 120 points; the list holds 128 before running into its own variables), the high words random.
     */
    public static function line(Cpu68k $c, Randomizer $rng): bool
    {
        while (true) {
            [$x, $y] = [$rng->getInt(40, 1000 - 1), $rng->getInt(40, 1000 - 1)];
            $pts = [$x, $y, ($x + $rng->getInt(-30, 31 - 1)), ($y + $rng->getInt(-30, 31 - 1))];
            if (self::lineEnds(...$pts)) {
                break;
            }
        }
        foreach ($pts as $k => $v) {
            $c->d[$k] = (($rng->getInt(0, (1 << 16) - 1) << 16) | ($v & 0xFFFF));
        }
        return true;
    }

    /**
     * The 32 x 32 block's place (A5-0x3e88 / -0x3e86) random within the level.
     */
    public static function block(Cpu68k $c, Randomizer $rng): bool
    {
        [$w, $h] = [$c->r16((A5 - 0x5452)), $c->r16((A5 - 0x5450))];
        $c->w16((A5 - 0x3E88), $rng->getInt(1, ($w - 32) - 1));
        $c->w16((A5 - 0x3E86), $rng->getInt(0, ($h - 32) - 1));
        return true;
    }

    /**
     * 2:0x52e6's Pascal arguments pushed (piece 0..15, x 0..290, y in the HUD's rows); double
     * size (A5-0x51ac) half the time; the Tiny-frame source (A5-0x585a = A5-0x1ef6) now and then,
     * when A5-0x60a6 is set.
     */
    public static function hudPiece(Cpu68k $c, Randomizer $rng): bool
    {
        if (($c->r16((A5 - 0x544A)) >= 300) || ($c->r16((A5 - 0x51AA)) !== 8)) {
            return false;
        }
        $c->a[7] = (($c->a[7] - 6) & 0xFFFFFFFF);
        $c->w16($c->a[7], $rng->getInt(0, 16 - 1));
        $c->w16(($c->a[7] + 2), $rng->getInt(0, 290 - 1));
        $c->w16(($c->a[7] + 4), (0xDA + $rng->getInt(0, 24 - 1)));
        $c->w16((A5 - 0x51AC), self::choose($rng, [0, 1]));
        if ($c->r32((A5 - 0x60A6)) && ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.4)) {
            $c->w16((A5 - 0x585A), $c->r16((A5 - 0x1EF6)));
        }
        return true;
    }

    /**
     * The world (map + 7960) 0..11 (past 9: no case), the depth 8 or now and then 4 (with the
     * first colour map + 7966 random).
     */
    public static function world(Cpu68k $c, Randomizer $rng): bool
    {
        $m = $c->r32((A5 - 0x5456));
        $c->w16(($m + 7960), $rng->getInt(0, 12 - 1));
        if ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.2) {
            $c->w16((A5 - 0x51AA), 4);
            $c->w16(($m + 7966), $rng->getInt(0, 20 - 1));
        }
        return true;
    }

    /**
     * 0..6 of the other icon (A5-0x6b2e), their colours random (A5-0x6b48), double size half the
     * time.
     */
    public static function icons(Cpu68k $c, Randomizer $rng): bool
    {
        if (($c->r16((A5 - 0x51AA)) !== 8) || !$c->r32((A5 - 0x6AA6))) {
            return false;
        }
        $c->w16((A5 - 0x6B2E), $rng->getInt(0, 7 - 1));
        for ($k = 0; $k < 14; ++$k) {
            $c->w8(((A5 - 0x6B48) + $k), $rng->getInt(0, 256 - 1));
        }
        $c->w16((A5 - 0x51AC), self::choose($rng, [0, 1]));
        return true;
    }

    /**
     * A5-0x3d5a 0xffff (the objects turned) most of the time.
     */
    public static function fileObjects(Cpu68k $c, Randomizer $rng): bool
    {
        $c->w16((A5 - 0x3D5A), (($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.8) ? 0xFFFF : $rng->getInt(0, (1 << 16) - 1)));
        return true;
    }

    /**
     * The rope from the point (A5-0x5438 / -0x5436) to its end (A5-0x33c6 / -0x33c4), a walk that
     * ends (_line_ends) within the level; its records into a scratch list below the stack
     * (A5-0x33cc); A5-0x53e1 set now and then (nothing drawn).
     */
    public static function rope(Cpu68k $c, Randomizer $rng): bool
    {
        if ($c->r16((A5 - 0x51AA)) !== 8) {
            return false;
        }
        [$w, $h] = [$c->r16((A5 - 0x5452)), $c->r16((A5 - 0x5450))];
        while (true) {
            [$x, $y] = [$rng->getInt(40, ($w - 40) - 1), $rng->getInt(40, ($h - 40) - 1)];
            $pts = [$x, $y, ($x + $rng->getInt(-30, 31 - 1)), ($y + $rng->getInt(-30, 31 - 1))];
            if (self::lineEnds(...$pts)) {
                break;
            }
        }
        $c->w16((A5 - 0x5438), $pts[0]);
        $c->w16((A5 - 0x5436), $pts[1]);
        $c->w16((A5 - 0x33C6), $pts[2]);
        $c->w16((A5 - 0x33C4), $pts[3]);
        $c->w32((A5 - 0x33CC), (($c->a[7] - 0x800) & 0xFFFFFFFF));
        $c->w8((A5 - 0x53E1), (($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.1) ? 1 : 0));
        return true;
    }

    /**
     * The rope's anchor stack (A5-0x2daa, 10 bytes: x, y, angle, side, length; 0..4 of them,
     * A5-0x2dac) laid out near a random point, the swing (A5-0x29a8), the angle (A5-0x540a) near
     * the last anchor's, the Tiny's point (A5-0x5440 / -0x543e) and the lengths random; places
     * within 100 pixels (7:0x3fd2's square root loops for ever on squares near 0xffff).
     */
    public static function anchors(Cpu68k $c, Randomizer $rng): bool
    {
        [$w, $h] = [$c->r16((A5 - 0x5452)), $c->r16((A5 - 0x5450))];
        $n = $rng->getInt(0, 5 - 1);
        $c->w16((A5 - 0x2DAC), $n);
        [$cx, $cy] = [$rng->getInt(100, max(101, ($w - 100)) - 1), $rng->getInt(100, max(101, ($h - 100)) - 1)];
        $last = $rng->getInt(-0x5A00, 0x5A00 - 1);
        for ($k = 0; $k < ($n + 1); ++$k) {
            $e = ((A5 - 0x2DAA) + (10 * $k));
            $c->w16($e, ($cx + $rng->getInt(-40, 41 - 1)));
            $c->w16(($e + 2), ($cy + $rng->getInt(-40, 41 - 1)));
            $last = $rng->getInt(-0x5A00, 0x5A00 - 1);
            $c->w16(($e + 4), ($last & 0xFFFF));
            $c->w16(($e + 6), self::choose($rng, [1, 0xFFFF]));
            $c->w16(($e + 8), $rng->getInt(1, 120 - 1));
        }
        $c->w16((A5 - 0x540A), (($last + $rng->getInt(-0x800, 0x800 - 1)) & 0xFFFF));
        $c->w16((A5 - 0x29A8), (self::choose($rng, [0, $rng->getInt(-0x400, 0x400 - 1)]) & 0xFFFF));
        $c->w16((A5 - 0x5440), ($cx + $rng->getInt(-40, 41 - 1)));
        $c->w16((A5 - 0x543E), ($cy + $rng->getInt(-40, 41 - 1)));
        $c->w16((A5 - 0x29B2), $rng->getInt(1, 120 - 1));
        $c->w16((A5 - 0x5858), $rng->getInt(0, (1 << 16) - 1));
        $c->w16((A5 - 0x29BC), $rng->getInt(0, (1 << 16) - 1));
        return true;
    }

    /**
     * 5:0x2f92's state: the step (A5-0x40fc) 0..0x20 (0x20 a third of the time), a list of 1..6
     * points (16 bytes; +6 the next place, +10 / +12 the place) below the stack (A5-0x51cc / -0x51c4),
     * the first within the level (so that the block at step 0x20 has a start), the object
     * re-placed at step 0x20 (A5-0x4160) the level's first when none.
     */
    public static function pointsStep(Cpu68k $c, Randomizer $rng): bool
    {
        if ($c->r16((A5 - 0x51AA)) !== 8) {
            return false;
        }
        $m = $c->r32((A5 - 0x5456));
        [$w, $h] = [(($c->r16($m) << 4) & 0xFFFF), (($c->r16(($m + 2)) << 4) & 0xFFFF)];
        if (($w < 80) || ($h < 80)) {
            return false;
        }
        $c->w16((A5 - 0x40FC), (($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.33) ? 0x20 : $rng->getInt(0, 0x20 - 1)));
        [$start, $n] = [(($c->a[7] - 0x400) & 0xFFFFFFFF), $rng->getInt(1, 7 - 1)];
        $c->w32((A5 - 0x51CC), $start);
        $c->w32((A5 - 0x51C4), ($start + (16 * $n)));
        for ($k = 0; $k < $n; ++$k) {
            $e = ($start + (16 * $k));
            $bytes = $rng->getBytes(16);
            $c->mem = substr_replace($c->mem, $bytes, $e, strlen($bytes));
            $inside = (($k === 0) || ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.7));
            $c->w16(($e + 10), ($inside ? $rng->getInt(40, ($w - 40) - 1) : $rng->getInt(0, (1 << 16) - 1)));
            $c->w16(($e + 12), ($inside ? $rng->getInt(40, ($h - 40) - 1) : $rng->getInt(0, (1 << 16) - 1)));
        }
        if (!$c->r32((A5 - 0x4160))) {
            $c->w32((A5 - 0x4160), ($m + 8318));
        }
        $c->w16((A5 - 0x4158), $rng->getInt(40, ($w - 40) - 1));
        $c->w16((A5 - 0x4156), $rng->getInt(40, ($h - 40) - 1));
        return true;
    }

    /**
     * 7:0x1fd2's inputs random: the speeds (A5-0x542a / -0x5428), the frame counters (A5-0x3990
     * 0..8, A5-0x3986), the flags A5-0x53ec / -0x53e2 / -0x53e3 (mostly clear), now and then the
     * state that hands over to 7:0x2f50 / 7:0x2e84 (A5-0x585a = 1, A5-0x53db = 1, A5-0x5402 = +-1).
     */
    public static function tinyFrame(Cpu68k $c, Randomizer $rng): bool
    {
        $c->w16((A5 - 0x542A), ($rng->getInt(-0x200, 0x200 - 1) & 0xFFFF));
        $c->w16((A5 - 0x5428), ($rng->getInt(-0x100, 0x200 - 1) & 0xFFFF));
        $c->w16((A5 - 0x3990), $rng->getInt(0, 9 - 1));
        $c->w16((A5 - 0x3986), $rng->getInt(0, 0x100 - 1));
        foreach ([(A5 - 0x53EC), (A5 - 0x53E2), (A5 - 0x53E3)] as $at) {
            $c->w8($at, (($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.15) ? 1 : 0));
        }
        $hand = ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.15);
        $c->w16((A5 - 0x585A), (($hand || ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.3)) ? 1 : 0));
        $c->w8((A5 - 0x53DB), ($hand ? 1 : self::choose($rng, [0, 1])));
        $c->w16((A5 - 0x5402), ($hand ? self::choose($rng, [1, 0xFFFF]) : self::choose($rng, [0, 1, 0xFFFF, 2])));
        return true;
    }

    /**
     * 7:0x2e84 / 7:0x2f50's inputs: _tiny_frame's, the strip (A5-0x399a) one of the turns' steps
     * or near them, A5-0x5434 around 4.
     */
    public static function tinyTurn(Cpu68k $c, Randomizer $rng): bool
    {
        self::tinyFrame($c, $rng);
        $c->w32((A5 - 0x399A), self::choose($rng, [0x230B0, 0x230C0, 0x29EB0, 0x29EC0, 0x23070, 0x23080, 0x23090, 0x230A0, 0x5000]));
        $c->w16((A5 - 0x5434), ($rng->getInt(-2, 9 - 1) & 0xFFFF));
        $c->w16((A5 - 0x3986), $rng->getInt(0, 9 - 1));
        return true;
    }

    /**
     * 7:0x1eaa's inputs: _tiny_frame's, slow x speeds mostly, the strip one of the idle ones
     * (0xf000, 0x14000, other), the frame 0..11, the rope's angle (A5-0x540c) random.
     */
    public static function tinyIdle(Cpu68k $c, Randomizer $rng): bool
    {
        self::tinyFrame($c, $rng);
        if ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.7) {
            $c->w16((A5 - 0x542A), ($rng->getInt(-0x14, 0x14 - 1) & 0xFFFF));
        }
        $c->w32((A5 - 0x399A), self::choose($rng, [0xF000, 0x14000, 0xC0, 0x5000]));
        $c->w16((A5 - 0x3990), $rng->getInt(0, 12 - 1));
        $c->w16((A5 - 0x540C), $rng->getInt(0, (1 << 16) - 1));
        return true;
    }

    /**
     * 4:0x40a on the song loaded (A5-0x5ad6): its samples turned again, or (half the time, the
     * markers cleared) turned for the first time.
     */
    public static function song(Cpu68k $c, Randomizer $rng): bool
    {
        $song = $c->r32((A5 - 0x5AD6));
        if (!$song) {
            return false;
        }
        if ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.5) {
            for ($k = 0; $k < 31; ++$k) {
                $c->w32((($song + 20) + (30 * $k)), 0);
            }
        }
        return true;
    }

    /**
     * 5:0x2392's inputs: the Tiny's place (A5-0x51bc / -0x51ba, 1/32 pixel) anywhere around the
     * level, its frame pointer one of the sheet's frames (A5-0x5486 + 16 x 16 cells), the piece
     * list below the stack when none.
     */
    public static function tinyPieces(Cpu68k $c, Randomizer $rng): bool
    {
        [$w, $h] = [$c->r16((A5 - 0x5452)), $c->r16((A5 - 0x5450))];
        $c->w16((A5 - 0x51BC), (($rng->getInt(-20, ($w + 20) - 1) * 32) & 0xFFFF));
        $c->w16((A5 - 0x51BA), (($rng->getInt(-20, ($h + 20) - 1) * 32) & 0xFFFF));
        $sheet = $c->r32((A5 - 0x5486));
        if ($sheet) {
            $c->w32((A5 - 0x3980), (($sheet + ($rng->getInt(0, 8 - 1) * 16)) + (($rng->getInt(0, 4 - 1) * 16) * 320)));
        }
        if (!$c->r32((A5 - 0x4144))) {
            $c->w32((A5 - 0x4144), (($c->a[7] - 0x1000) & 0xFFFFFFFF));
        }
        return true;
    }

    /**
     * 8:0x41b6's inputs: one of the level's objects made live (+12 = 1..3, +0 / +1 zero), its
     * last move (+72 / +74 against +76 / +78) small, the Tiny's probe point (A5-0x51bc / 32 + 8,
     * A5-0x51ba / 32 + 16 .. + 23) at the object's box corner (+76 / +78) give or take; the flags
     * A5-0x53f6 / -0x53df / -0x53e2 / -0x53e1 mostly clear, A5-0x53ec any; the rope's speed,
     * length and angle random.
     */
    public static function ride(Cpu68k $c, Randomizer $rng): bool
    {
        $m = $c->r32((A5 - 0x5456));
        $o = (($m + 8318) + (0x698 * $rng->getInt(0, 10 - 1)));
        $c->w8(($o + 12), $rng->getInt(1, 4 - 1));
        $c->w8($o, 0);
        $c->w8(($o + 1), 0);
        [$bx, $by] = [$c->r16(($o + 76)), $c->r16(($o + 78))];
        $c->w16(($o + 72), (($bx + $rng->getInt(-3, 4 - 1)) & 0xFFFF));
        $c->w16(($o + 74), (($by + $rng->getInt(-3, 4 - 1)) & 0xFFFF));
        [$px, $py] = [($bx + $rng->getInt(-4, 24 - 1)), ($by + $rng->getInt(-8, 24 - 1))];
        $c->w16((A5 - 0x51BC), ((($px - 8) * 32) & 0xFFFF));
        $c->w16((A5 - 0x51BA), (((($py - 16) - $rng->getInt(0, 8 - 1)) * 32) & 0xFFFF));
        $c->w16((A5 - 0x53F6), (($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.05) ? 1 : 0));
        foreach ([(A5 - 0x53DF), (A5 - 0x53E2), (A5 - 0x53E1)] as $at) {
            $c->w8($at, (($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.08) ? 1 : 0));
        }
        $c->w8((A5 - 0x53EC), self::choose($rng, [0, 0, 1, 3]));
        $c->w16((A5 - 0x5858), $rng->getInt(0, (1 << 16) - 1));
        $c->w16((A5 - 0x29B2), $rng->getInt(1, 200 - 1));
        $c->w16((A5 - 0x540A), $rng->getInt(0, (1 << 16) - 1));
        return true;
    }

    /**
     * 7:0x6e36's state: the fills on (A5-0x5412), each of the 10 a span on a random row within the
     * level (or none, 0xffff), its limit / floor near, its amount -400..400 and counts mostly 0.
     */
    public static function fills(Cpu68k $c, Randomizer $rng): bool
    {
        $m = $c->r32((A5 - 0x5456));
        [$w, $h] = [$c->r16((A5 - 0x5452)), $c->r16((A5 - 0x5450))];
        $c->w16((A5 - 0x5412), (($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.1) ? 0 : 1));
        for ($k = 0; $k < 10; ++$k) {
            $rec = (($k < 5) ? (($m + 7998) + (8 * $k)) : (($m + 25378) + (8 * ($k - 5))));
            if ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.2) {
                $c->w16($rec, 0xFFFF);
                continue;
            }
            $x0 = $rng->getInt(0, ($w - 40) - 1);
            $y = $rng->getInt(2, ($h - 2) - 1);
            $c->w16($rec, $x0);
            $c->w16(($rec + 2), $y);
            $c->w16(($rec + 4), ($x0 + $rng->getInt(1, 40 - 1)));
            $c->w16(($rec + 6), ($y + $rng->getInt(-2, 3 - 1)));
            $c->w16(((A5 - 0x51EE) + (2 * $k)), ($y + $rng->getInt(-2, 3 - 1)));
            $ctl = ((A5 - 0x533E) + (6 * $k));
            $c->w16($ctl, ($rng->getInt(-400, 400 - 1) & 0xFFFF));
            $c->w16(($ctl + 2), self::choose($rng, [0, 0, $rng->getInt(0, 40 - 1)]));
            $c->w16(($ctl + 4), self::choose($rng, [0, 0, $rng->getInt(0, 40 - 1)]));
        }
        $q = (A5 - 0x5252);
        for ($k = 0; $k < 12; ++$k) {
            $c->w16((($q + (10 * $k)) + 8), 0xFFFF);
        }
        return true;
    }

    /**
     * 2:0x79b6's Pascal arguments pushed: a handle chain laid out below the stack to the level
     * bitmap (its base through ->+2 ->->), 1..40 rows; double size (A5-0x116 = 640) half the time.
     */
    public static function picture(Cpu68k $c, Randomizer $rng): bool
    {
        $base = $c->r32((A5 - 0x1A96));
        if (!$base || !$c->r32((A5 - 0x5D90))) {
            return false;
        }
        $rows = $rng->getInt(1, 41 - 1);
        $c->a[7] = (($c->a[7] - 12) & 0xFFFFFFFF);
        $sp = $c->a[7];
        $chain = (($sp - 0x200) & 0xFFFFFFFF);
        $c->w32(($chain + 2), ($chain + 8));
        $c->w32(($chain + 8), ($chain + 12));
        $c->w32(($chain + 12), $base);
        $c->w32($sp, $chain);
        $c->w16(($sp + 8), $rows);
        $double = (($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.5) && $c->r32((A5 - 0x5D94)));
        $c->w32((A5 - 0x116), ($double ? 640 : 320));
        return true;
    }

    /**
     * 8:0x4e4e's inputs: A0 one of the level's objects moved a few pixels from its place (into the
     * ground now and then), A2 a box (0, 0, 12..28, 12..28) laid out below the stack.
     */
    public static function push(Cpu68k $c, Randomizer $rng): bool
    {
        $m = $c->r32((A5 - 0x5456));
        $o = (($m + 8318) + (0x698 * $rng->getInt(0, 10 - 1)));
        foreach ([72, 74] as $off) {
            $c->w16(($o + $off), (($c->r16(($o + $off)) + $rng->getInt(-6, 7 - 1)) & 0xFFFF));
        }
        $box = (($c->a[7] - 0x300) & 0xFFFFFFFF);
        $c->w16($box, 0);
        $c->w16(($box + 2), 0);
        $c->w16(($box + 4), $rng->getInt(12, 29 - 1));
        $c->w16(($box + 6), $rng->getInt(12, 29 - 1));
        [$c->a[0], $c->a[2]] = [$o, $box];
        return true;
    }

    /**
     * 7:0x7266's inputs: the 5 first fill records small rectangles within the level (or none),
     * the colours map + 25428 / 25429 one of a pixel there, the level 2 or 15 now and then.
     */
    public static function fillRects(Cpu68k $c, Randomizer $rng): bool
    {
        if ($c->r16((A5 - 0x51AA)) !== 8) {
            return false;
        }
        $m = $c->r32((A5 - 0x5456));
        [$w, $h] = [$c->r16((A5 - 0x5452)), $c->r16((A5 - 0x5450))];
        for ($k = 0; $k < 5; ++$k) {
            $rec = (($m + 7998) + (8 * $k));
            if ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.2) {
                $c->w16($rec, 0xFFFF);
                continue;
            }
            [$x, $y] = [$rng->getInt(0, ($w - 30) - 1), $rng->getInt(0, ($h - 30) - 1)];
            $c->w16($rec, $x);
            $c->w16(($rec + 2), $y);
            $c->w16(($rec + 4), ($x + $rng->getInt(-2, 24 - 1)));
            $c->w16(($rec + 6), ($y + $rng->getInt(-2, 24 - 1)));
        }
        $row = $c->r32(((A5 - 0x1A96) + (4 * $rng->getInt(0, $h - 1))));
        $c->w8(($m + 25428), $rng->getInt(0, 256 - 1));
        $c->w8(($m + 25429), $c->r8(($row + $rng->getInt(0, $w - 1))));
        if ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.1) {
            $c->w16((A5 - 0x544A), self::choose($rng, [2, 0xF]));
        }
        return true;
    }

    /**
     * 5:0x34c8 / 5:0x35a6's registers: a tile place in the sheet (D4 0..304, D5 0..184) and a
     * place in the level (D2, D3) a tile from its edges; the high words random.
     */
    public static function tile(Cpu68k $c, Randomizer $rng): bool
    {
        [$w, $h] = [$c->r16((A5 - 0x5452)), $c->r16((A5 - 0x5450))];
        $vals = [$rng->getInt(0, ($h - 16) - 1), $rng->getInt(0, 305 - 1), $rng->getInt(0, 185 - 1)];
        $c->d[2] = (($rng->getInt(0, (1 << 16) - 1) << 16) | $rng->getInt(0, ($w - 16) - 1));
        $c->d[3] = (($rng->getInt(0, (1 << 16) - 1) << 16) | $vals[0]);
        $c->d[4] = (($rng->getInt(0, (1 << 16) - 1) << 16) | $vals[1]);
        $c->d[5] = (($rng->getInt(0, (1 << 16) - 1) << 16) | $vals[2]);
        return (bool) $c->r32((A5 - 0x5494));
    }

    /**
     * 7:0x6d3c's inputs: A1 a rectangle laid out below the stack within the level, the pattern
     * (A5-0x673c) the long at a random place of the clean bitmap there (or random), often 4 bytes of
     * one colour.
     */
    public static function findRun(Cpu68k $c, Randomizer $rng): bool
    {
        if ($c->r16((A5 - 0x51AA)) !== 8) {
            return false;
        }
        [$w, $h] = [$c->r16((A5 - 0x5452)), $c->r16((A5 - 0x5450))];
        [$x, $y] = [$rng->getInt(0, ($w - 64) - 1), $rng->getInt(0, ($h - 24) - 1)];
        $rec = (($c->a[7] - 0x300) & 0xFFFFFFFF);
        $c->w16($rec, $x);
        $c->w16(($rec + 2), $y);
        $c->w16(($rec + 4), ($x + $rng->getInt(0, 48 - 1)));
        $c->w16(($rec + 6), ($y + $rng->getInt(0, 20 - 1)));
        $c->a[1] = $rec;
        $row = $c->r32(((A5 - 0xDD6) + (4 * ($y + $rng->getInt(0, 20 - 1)))));
        $b = $c->r8((($row + $x) + $rng->getInt(0, 48 - 1)));
        $c->w32((A5 - 0x673C), (($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.7) ? ($b * 0x01010101) : $rng->getInt(0, (1 << 32) - 1)));
        return true;
    }

    /**
     * 4:0xc76's inputs: the voice (A5-0x5acc) 0..3, its record's words +0 / +2 (sample nibbles,
     * parameter) and volume (+18), the channel's volume (+8) random; no sample a quarter of the time.
     */
    public static function vslide(Cpu68k $c, Randomizer $rng): bool
    {
        $v = $rng->getInt(0, 4 - 1);
        $c->w16((A5 - 0x5ACC), $v);
        [$rec, $ch] = [((A5 - 0x5B8E) + (0x2E * $v)), ((A5 - 0x5BEE) + (0x18 * $v))];
        $c->w16($rec, $rng->getInt(0, (1 << 16) - 1));
        $c->w16(($rec + 2), $rng->getInt(0, (1 << 16) - 1));
        if ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.25) {
            $c->w8($rec, ($c->r8($rec) & 0x0F));
            $c->w8(($rec + 2), ($c->r8(($rec + 2)) & 0x0F));
        }
        $c->w16(($rec + 18), (($rng->getInt(0, (1 << 8) - 1) << 8) | $rng->getInt(0, 0x48 - 1)));
        $c->w16(($ch + 8), $rng->getInt(0, (1 << 16) - 1));
        return true;
    }

    /**
     * A point (A5-0x5438 / -0x5436) anywhere in or around the level.
     */
    public static function point(Cpu68k $c, Randomizer $rng): bool
    {
        [$w, $h] = [$c->r16((A5 - 0x5452)), $c->r16((A5 - 0x5450))];
        $c->w16((A5 - 0x5438), ($rng->getInt(-20, ($w + 20) - 1) & 0xFFFF));
        $c->w16((A5 - 0x5436), ($rng->getInt(-20, ($h + 20) - 1) & 0xFFFF));
        return true;
    }

    /**
     * 5:0x3872's registers (it jumps into 5:0x3896): a place in the level (D2, D3) a tile from
     * its edges, the high words random.
     */
    public static function tileBoth(Cpu68k $c, Randomizer $rng): bool
    {
        [$w, $h] = [$c->r16((A5 - 0x5452)), $c->r16((A5 - 0x5450))];
        $c->d[2] = (($rng->getInt(0, (1 << 16) - 1) << 16) | $rng->getInt(0, ($w - 16) - 1));
        $c->d[3] = (($rng->getInt(0, (1 << 16) - 1) << 16) | $rng->getInt(0, ($h - 16) - 1));
        return ((bool) $c->r32((A5 - 0x5494)) && ($c->r16((A5 - 0x51AA)) === 8));
    }

    /**
     * 9:0xa84's inputs: double size (A5-0x51ac) and depth (A5-0x51aa: 8 or 4) each half the time.
     */
    public static function iconArea(Cpu68k $c, Randomizer $rng): bool
    {
        $c->w16((A5 - 0x51AC), self::choose($rng, [0, 1]));
        $c->w16((A5 - 0x51AA), self::choose($rng, [8, 4]));
        return (bool) $c->r32((A5 - 0x5D90));
    }

    /**
     * 8:0x4aa4's inputs: A0 one of the level's objects, A1 an action record laid out below the
     * stack (anchor 0..9, speed 0..8, kind 0..6), the object's anchor override (+102) mostly none,
     * its count (+80) 0..6, the Tiny near.
     */
    public static function objectStep(Cpu68k $c, Randomizer $rng): bool
    {
        $m = $c->r32((A5 - 0x5456));
        $o = (($m + 8318) + (0x698 * $rng->getInt(0, 10 - 1)));
        $rec = (($c->a[7] - 0x300) & 0xFFFFFFFF);
        $c->w16(($rec + 4), $rng->getInt(0, 10 - 1));
        $c->w16(($rec + 6), $rng->getInt(0, 9 - 1));
        $c->w8(($rec + 8), $rng->getInt(0, 7 - 1));
        $c->w16(($o + 102), (($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.8) ? 0xFFFF : $rng->getInt(0, 10 - 1)));
        $c->w16(($o + 80), $rng->getInt(0, 7 - 1));
        [$x, $y] = [$c->r16(($o + 72)), $c->r16(($o + 74))];
        $c->w16((A5 - 0x51BC), (((($x + 8) + $rng->getInt(-20, 21 - 1)) * 32) & 0xFFFF));
        $c->w16((A5 - 0x51BA), (((($y + 8) + $rng->getInt(-20, 21 - 1)) * 32) & 0xFFFF));
        [$c->a[0], $c->a[1]] = [$o, $rec];
        return true;
    }

    /**
     * 7:0x50a2's inputs: 0..8 rope pixel records (A5-0x33ba, then longs every 5 bytes from
     * A5-0x33b8, as 7:0x50a2 reads them) at addresses of the shown bitmap near one of the level's
     * objects (its place +72 / +74), its move (+72 against +76) and +92 random; A5-0x35e0 mostly
     * clear.
     */
    public static function ropeRecords(Cpu68k $c, Randomizer $rng): bool
    {
        if ($c->r16((A5 - 0x51AA)) !== 8) {
            return false;
        }
        $m = $c->r32((A5 - 0x5456));
        $o = (($m + 8318) + (0x698 * $rng->getInt(0, 10 - 1)));
        $c->w8(($o + 12), $rng->getInt(1, 4 - 1));
        $c->w8($o, 0);
        $c->w8(($o + 1), 0);
        $w = $c->r16((A5 - 0x5452));
        $row0 = $c->r32((A5 - 0x1A96));
        $n = $rng->getInt(0, 9 - 1);
        $c->w16((A5 - 0x33BA), $n);
        for ($k = 0; $k < $n; ++$k) {
            [$x, $y] = [($c->r16(($o + 72)) + $rng->getInt(-4, 24 - 1)), ($c->r16(($o + 74)) + $rng->getInt(-4, 24 - 1))];
            $c->w32(((A5 - 0x33B8) + (5 * $k)), ((($row0 + ($y * $w)) + $x) & 0xFFFFFFFF));
        }
        if ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.5) {
            $c->w32(($o + 76), ($c->r32(($o + 72)) ^ self::choose($rng, [1, 0x10000])));
        }
        $c->w16(($o + 92), self::choose($rng, [0, 0, 1]));
        $c->w8((A5 - 0x35E0), (($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.1) ? 1 : 0));
        $c->w8((A5 - 0x53EC), 1);
        return true;
    }

    /**
     * 5:0x4392's Pascal arguments pushed: a Pascal string (1..10 of letters, digits, ' ', '+',
     * 'I', 'i') laid out below the stack, x 0..240, y 0..180, the screen as the base, its row length.
     */
    public static function text(Cpu68k $c, Randomizer $rng): bool
    {
        if (!$c->r32((A5 - 0x3D98)) || !$c->r32((A5 - 0x5D90))) {
            return false;
        }
        $text = '';
        for ($i = 0, $length = $rng->getInt(1, 11 - 1); $i < $length; ++$i) {
            $text .= self::choose($rng, str_split('ABCIYZaiy +09M'));
        }
        $sp = (($c->a[7] - 20) & 0xFFFFFFFF);
        $s = (($sp - 0x100) & 0xFFFFFFFF);
        $c->mem[$s] = chr(strlen($text));
        $bytes = $text;
        $c->mem = substr_replace($c->mem, $bytes, ($s + 1), strlen($bytes));
        $c->a[7] = $sp;
        $c->w32($sp, $s);
        $c->w16(($sp + 4), $rng->getInt(0, 240 - 1));
        $c->w16(($sp + 6), $rng->getInt(0, 180 - 1));
        $c->w32(($sp + 8), $c->r32((A5 - 0x5D90)));
        $c->w16(($sp + 12), ($c->r32((A5 - 0x112)) & 0xFFFF));
        return true;
    }

    /**
     * 4:0x1270 / 4:0x1354's inputs: the voice (A5-0x5acc) 0..3, its record's words +0 / +2 (sample
     * nibbles; none a quarter of the time), +10, +14, +16, +31, +35 random, sample numbers 1..31.
     */
    public static function voiceRecord(Cpu68k $c, Randomizer $rng): bool
    {
        $v = $rng->getInt(0, 4 - 1);
        $c->w16((A5 - 0x5ACC), $v);
        $rec = ((A5 - 0x5B8E) + (0x2E * $v));
        $sample = (($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.25) ? 0 : $rng->getInt(1, 32 - 1));
        $c->w8($rec, (($sample & 0xF0) | $rng->getInt(0, 16 - 1)));
        $c->w8(($rec + 1), $rng->getInt(0, (1 << 8) - 1));
        $c->w8(($rec + 2), ((($sample & 0xF) << 4) | $rng->getInt(0, 16 - 1)));
        $c->w8(($rec + 3), $rng->getInt(0, (1 << 8) - 1));
        $c->w32(($rec + 10), $rng->getInt(0, (1 << 32) - 1));
        $c->w16(($rec + 14), $rng->getInt(0, (1 << 16) - 1));
        $c->w16(($rec + 16), $rng->getInt(0, (1 << 16) - 1));
        $c->w8(($rec + 31), $rng->getInt(0, (1 << 8) - 1));
        $c->w8(($rec + 35), $rng->getInt(0, (1 << 8) - 1));
        return (bool) $c->r32((A5 - 0x5AAE));
    }

    /**
     * 8:0x334a / 8:0x33ea's inputs: A0 one of the level's objects (live), A1 a record laid out below
     * the stack whose box (+0x46: 0, 0, 8..32, 8..32), another object near it now and then.
     */
    public static function sideObject(Cpu68k $c, Randomizer $rng): bool
    {
        $m = $c->r32((A5 - 0x5456));
        $k = $rng->getInt(0, 10 - 1);
        $o = (($m + 8318) + (0x698 * $k));
        $rec = (($c->a[7] - 0x300) & 0xFFFFFFFF);
        $c->w16(($rec + 0x46), 0);
        $c->w16(($rec + 0x48), 0);
        $c->w16(($rec + 0x4A), $rng->getInt(8, 33 - 1));
        $c->w16(($rec + 0x4C), $rng->getInt(8, 33 - 1));
        if ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.5) {
            $p = (($m + 8318) + (0x698 * (($k + 1) % 10)));
            $c->w8(($p + 12), $rng->getInt(1, 4 - 1));
            $c->w8($p, 0);
            $c->w8(($p + 1), 0);
            foreach ([72, 74, 76, 78] as $off) {
                $c->w16(($p + $off), (($c->r16(($o + (in_array($off, [72, 76], true) ? 72 : 74))) + $rng->getInt(-12, 13 - 1)) & 0xFFFF));
            }
        }
        [$c->a[0], $c->a[1]] = [$o, $rec];
        return ($c->r16((A5 - 0x51AA)) === 8);
    }

    /**
     * 3:0x1a2a's inputs: D3 any word (levels 0..400 mostly), D0-D2 random high words, A1 a buffer
     * below the stack.
     */
    public static function password(Cpu68k $c, Randomizer $rng): bool
    {
        $c->d[3] = (($rng->getInt(0, (1 << 16) - 1) << 16) | (($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.7) ? $rng->getInt(0, 401 - 1) : $rng->getInt(0, (1 << 16) - 1)));
        for ($k = 0; $k < 3; ++$k) {
            $c->d[$k] = $rng->getInt(0, (1 << 32) - 1);
        }
        $c->a[1] = (($c->a[7] - 0x200) & 0xFFFFFFFF);
        return true;
    }

    /**
     * 8:0x1e6c's inputs: a rectangle (D0, D1, D3 1..24 wide, D6 1..24 high) within the level, the
     * sheet's place (A5-0x2488 / -0x2486) within its 320 x 200, A4 a record below the stack.
     */
    public static function mask(Cpu68k $c, Randomizer $rng): bool
    {
        [$w, $h] = [$c->r16((A5 - 0x5452)), $c->r16((A5 - 0x5450))];
        $c->d[0] = (($rng->getInt(0, (1 << 16) - 1) << 16) | $rng->getInt(0, ($w - 30) - 1));
        $c->d[1] = (($rng->getInt(0, (1 << 16) - 1) << 16) | $rng->getInt(0, ($h - 30) - 1));
        $c->d[3] = (($rng->getInt(0, (1 << 16) - 1) << 16) | $rng->getInt(1, 25 - 1));
        $c->d[6] = $rng->getInt(1, 25 - 1);
        $c->w16((A5 - 0x2488), $rng->getInt(0, 290 - 1));
        $c->w16((A5 - 0x2486), $rng->getInt(0, 170 - 1));
        $c->a[4] = (($c->a[7] - 0x200) & 0xFFFFFFFF);
        return (bool) $c->r32((A5 - 0x51D6));
    }

    /**
     * 5:0x21ae's inputs: _pieces, the line (A5-0x53f4) near the first piece's row, the waves'
     * first index (A5-0x4124) random.
     */
    public static function piecesFall(Cpu68k $c, Randomizer $rng): bool
    {
        if (!self::pieces($c, $rng)) {
            return false;
        }
        $y = $c->r16(($c->r32((A5 - 0x4144)) + 2));
        $c->w16((A5 - 0x53F4), (($y + $rng->getInt(-4, 30 - 1)) & 0xFFFF));
        $c->w16((A5 - 0x4124), $rng->getInt(0, 64 - 1));
        return true;
    }

    /**
     * 4:0x88e's inputs: _voice_record, the note one of the table's (or not), the fine-tune 0..15.
     */
    public static function portamento(Cpu68k $c, Randomizer $rng): bool
    {
        self::voiceRecord($c, $rng);
        $v = $c->r16((A5 - 0x5ACC));
        $rec = ((A5 - 0x5B8E) + (0x2E * $v));
        $table = $c->r32((A5 - 0x5D20));
        if (!$table) {
            return false;
        }
        if ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.8) {
            $note = $c->r16(($table + (2 * $rng->getInt(0, 0x24 - 1))));
            $c->w16($rec, (($c->r16($rec) & 0xF000) | ($note & 0xFFF)));
        }
        $c->w8(($rec + 18), $rng->getInt(0, 16 - 1));
        if ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.3) {
            $c->w16(($rec + 16), $c->r16(($table + (2 * $rng->getInt(0, 0x24 - 1)))));
        }
        return true;
    }

    /**
     * The frame choosers' flags: _tiny_frame's, A5-0x53d6..-0x53d9 (0..2), A5-0x248a (-1..3), the
     * y speed low now and then, A5-0x3986 0..3 mostly.
     */
    public static function tinyFlags(Cpu68k $c, Randomizer $rng): bool
    {
        self::tinyFrame($c, $rng);
        foreach ([(A5 - 0x53D6), (A5 - 0x53D7), (A5 - 0x53D8), (A5 - 0x53D9)] as $at) {
            $c->w8($at, self::choose($rng, [0, 0, 1, 2]));
        }
        $c->w8((A5 - 0x248A), ($rng->getInt(-1, 4 - 1) & 0xFF));
        $c->w16((A5 - 0x585A), self::choose($rng, [0, 1, 4, 4]));
        if ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.5) {
            $c->w16((A5 - 0x5428), ($rng->getInt(-0x40, 0x40 - 1) & 0xFFFF));
        }
        if ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.7) {
            $c->w16((A5 - 0x3986), (($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.6) ? $rng->getInt(0, 4 - 1) : $rng->getInt(0, 13 - 1)));
        }
        $c->w16((A5 - 0x3990), ($rng->getInt(-1, 5 - 1) & 0xFFFF));
        return true;
    }

    /**
     * 2:0x6406's list laid out below the stack: 1..6 points (14 bytes from the count's word) near a
     * random rectangle, their speeds -6..6, the bounds after them.
     */
    public static function bounce(Cpu68k $c, Randomizer $rng): bool
    {
        $base = (($c->a[7] - 0x300) & 0xFFFFFFFF);
        $n = $rng->getInt(1, 7 - 1);
        $c->w16($base, $n);
        [$x0, $y0] = [$rng->getInt(0, 200 - 1), $rng->getInt(0, 150 - 1)];
        [$x1, $y1] = [($x0 + $rng->getInt(10, 100 - 1)), ($y0 + $rng->getInt(10, 80 - 1))];
        for ($k = 0; $k < $n; ++$k) {
            $e = (($base + 2) + (14 * $k));
            $bytes = $rng->getBytes(14);
            $c->mem = substr_replace($c->mem, $bytes, $e, strlen($bytes));
            $c->w16(($e + 6), ($rng->getInt(($x0 - 4), ($x1 + 5) - 1) & 0xFFFF));
            $c->w16(($e + 8), ($rng->getInt(($y0 - 4), ($y1 + 5) - 1) & 0xFFFF));
            $c->w16(($e + 10), ($rng->getInt(-6, 7 - 1) & 0xFFFF));
            $c->w16(($e + 12), ($rng->getInt(-6, 7 - 1) & 0xFFFF));
        }
        $b = ((($base + 2) + (14 * $n)) + 6);
        $c->w16($b, $x0);
        $c->w16(($b + 2), $y0);
        $c->w16(($b + 4), $x1);
        $c->w16(($b + 6), $y1);
        $c->a[0] = $base;
        return true;
    }

    /**
     * 8:0xb3a's inputs: one of the level's objects made a candidate now and then (state 1..3, +1
     * set, +0 = 1), the point near it, D1 random.
     */
    public static function shadowPoint(Cpu68k $c, Randomizer $rng): bool
    {
        $m = $c->r32((A5 - 0x5456));
        $o = (($m + 8318) + (0x698 * $rng->getInt(0, 10 - 1)));
        if ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.6) {
            $c->w8(($o + 12), $rng->getInt(1, 4 - 1));
            $c->w8(($o + 1), 1);
            $c->w8($o, 1);
            $w = $c->r16(((A5 - 0x53CC) + (2 * $c->r16(($o + 86)))));
            $box = (($o + (($w & 0x8000) ? ($w - 0x10000) : $w)) + 0x6DE);
            $c->w16($box, 0);
            $c->w16(($box + 2), $rng->getInt(0, 8 - 1));
            $c->w16(($box + 4), $rng->getInt(16, 40 - 1));
            $c->w16(($box + 6), $rng->getInt(16, 40 - 1));
        }
        $c->w16((A5 - 0x5438), (($c->r16(($o + 72)) + $rng->getInt(-4, 40 - 1)) & 0xFFFF));
        $c->w16((A5 - 0x5436), (($c->r16(($o + 74)) + $rng->getInt(-4, 40 - 1)) & 0xFFFF));
        $c->d[1] = $rng->getInt(0, (1 << 32) - 1);
        return true;
    }

    /**
     * 5:0x3448's registers: a 16 x 16 place within the level (D2, D3), depth 4 now and then.
     */
    public static function skyBlock(Cpu68k $c, Randomizer $rng): bool
    {
        [$w, $h] = [$c->r16((A5 - 0x5452)), $c->r16((A5 - 0x5450))];
        $c->d[2] = (($rng->getInt(0, (1 << 16) - 1) << 16) | $rng->getInt(0, ($w - 16) - 1));
        $c->d[3] = (($rng->getInt(0, (1 << 16) - 1) << 16) | $rng->getInt(0, ($h - 16) - 1));
        $row = $c->r32(((A5 - 0xDD6) + (4 * ($c->d[3] & 0xFFFF))));
        $iterations = $rng->getInt(0, 30 - 1);
        for ($iteration = 0; $iteration < $iterations; ++$iteration) {
            $c->w8(((($row + ($c->d[2] & 0xFFFF)) + $rng->getInt(0, 16 - 1)) + ($rng->getInt(0, 16 - 1) * $c->r16((A5 - 0x5452)))), self::choose($rng, [7, 0x3E]));
        }
        if ($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.1) {
            $c->w16((A5 - 0x51AA), 4);
        }
        return true;
    }

    /**
     * 5:0x31a0's state: _points_step's point list, the step 0..0x20 (non-zero mostly), the blend
     * table's weights 0..32, the four words random.
     */
    public static function blend(Cpu68k $c, Randomizer $rng): bool
    {
        self::pointsStep($c, $rng);
        $c->w16((A5 - 0x40FC), $rng->getInt(0, 0x21 - 1));
        for ($k = 0; $k < 0x20; ++$k) {
            $c->w16(((A5 - 0x422E) + (4 * $k)), $rng->getInt(0, 33 - 1));
            $c->w16((((A5 - 0x422E) + (4 * $k)) + 2), $rng->getInt(0, (1 << 16) - 1));
        }
        foreach ([(A5 - 0x2458), (A5 - 0x245E), (A5 - 0x2456), (A5 - 0x245C)] as $at) {
            $c->w16($at, $rng->getInt(0, (1 << 16) - 1));
        }
        return true;
    }

    /**
     * 4:0x11c4's inputs: _voice_record, A5-0x5bfc the parameter's low nibble half the time.
     */
    public static function sampleVolume(Cpu68k $c, Randomizer $rng): bool
    {
        self::voiceRecord($c, $rng);
        $rec = ((A5 - 0x5B8E) + (0x2E * $c->r16((A5 - 0x5ACC))));
        $c->w8((A5 - 0x5BFC), (($rng->getFloat(0.0, 1.0, IntervalBoundary::ClosedOpen) < 0.5) ? ($c->r8(($rec + 3)) & 0xF) : $rng->getInt(0, 16 - 1)));
        return (bool) $c->r32((A5 - 0x5AAE));
    }

    /**
     * 8:0x3a20's inputs: 0..5 entries of A5-0x5302 taken then a free one (or none), D0 / D1 a place,
     * D2 the kind 0..4, the Tiny's point random.
     */
    public static function sparkSpawn(Cpu68k $c, Randomizer $rng): bool
    {
        $n = $rng->getInt(0, 6 - 1);
        $end = $c->r32((A5 - 0x545A));
        for ($k = 0; $k < $n; ++$k) {
            $c->w16((((A5 - 0x5302) + (12 * $k)) + 8), $rng->getInt(1, 5 - 1));
        }
        if (((A5 - 0x5302) + (12 * $n)) < $end) {
            $c->w16((((A5 - 0x5302) + (12 * $n)) + 8), 0);
        }
        $c->d[0] = (($rng->getInt(0, (1 << 16) - 1) << 16) | $rng->getInt(0, 1000 - 1));
        $c->d[1] = (($rng->getInt(0, (1 << 16) - 1) << 16) | $rng->getInt(0, 1000 - 1));
        $c->d[2] = (($c->d[2] & 0xFFFF0000) | $rng->getInt(0, 5 - 1));
        $c->w16((A5 - 0x5408), $rng->getInt(0, 1000 - 1));
        $c->w16((A5 - 0x5406), $rng->getInt(0, 1000 - 1));
        return true;
    }

    /**
     * 3:0xe2e's input: the level (A5-0x544a) 0..400 and its special ones.
     */
    public static function levelBytes(Cpu68k $c, Randomizer $rng): bool
    {
        $c->w16((A5 - 0x544A), self::choose($rng, [0x11, 0x1A, 0x43, 0x64, 0x65, $rng->getInt(0, 401 - 1)]));
        return true;
    }

    private static function choose(Randomizer $rng, array $values): int|string
    {
        return $values[$rng->getInt(0, count($values) - 1)];
    }
}
