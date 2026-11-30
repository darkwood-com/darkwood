#!/usr/bin/env python3
"""Check the Native rewrites call by call against the generated code (NATIVE_PLAN.md, step 1).

The Python port plays a level (tools/port68k/boot.py's start, then play_level's frame body);
every call of a rewritten routine runs twice from the same state, the generated routine and the
rewrite: the whole memory and the registers must come out the same. The condition codes are
reported apart: the generated code computes a flag only where it is read, so its dead flags are
not the original's; tools/port68k/boot.py --native plays the rewrites against the original
itself, where a wrong live flag would show.

    nix-shell --run 'nice -n 19 python3 -I tools/native/check.py mac-1.1 0 20 40 --frames 300'
"""

from __future__ import annotations

import argparse
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path[:0] = [str(ROOT / "tools" / "port68k"), str(ROOT / "tools" / "emu"), str(ROOT / "tools" / "port68k" / "out"),
                str(ROOT / "tools" / "native")]
import boot  # noqa: E402
import game  # noqa: E402
import objects  # noqa: E402
import tiny  # noqa: E402
import behaviour  # noqa: E402
import sound  # noqa: E402

KEYS = "-*20,R*90,U*15,R*60,L*40,U*10,R*200"
A5 = 0x400000
# Inputs that --fuzz replaces with random values for a routine (address, size): paths the levels
# played rarely take (the Tiny at an edge, the view clamped...). Synthetic inputs, not gameplay.
_TINY = [(A5 - 0x51BC, 2), (A5 - 0x51BA, 2), (A5 - 0x542A, 2), (A5 - 0x5428, 2)]
FUZZ = {
    "f_2_69c4": [(A5 - 0x102, 4), (A5 - 0xFE, 4)],
    "f_8_870": _TINY + [(A5 - 0x5408, 2), (A5 - 0x544A, 2), (A5 - 0x3B25, 1)],
    "f_8_14b6": _TINY,
    "f_8_15ae": _TINY,
    "f_8_3f46": _TINY,
    "f_2_5726": _TINY, "f_2_57fa": _TINY, "f_2_58ce": _TINY,
    "f_8_1490": _TINY,
    "f_4_1114": [(A5 - 0x5C00 + 1, 1), (A5 - 0x5C00 + 2, 2), (A5 - 0x5C00 + 5, 1), (A5 - 0x5C00 + 12, 5)],
    "f_2_2b88": [(A5 - 0x6F5E, 4)],
    "f_4_960": [(A5 - 0x5B7E, 4), (A5 - 0x5B78, 4), (A5 - 0x5B6F, 1)],
    "f_4_c76": [(A5 - 0x5B8E, 4), (A5 - 0x5B8E + 18, 2), (A5 - 0x5BE6, 2)],
    "f_4_aae": [(A5 - 0x5B7E, 2), (A5 - 0x5B74, 2)],
}


def _particles(c, rng):
    """Four particles (A5-0x2892, 16 bytes) with random places (half pixels within the level),
    previous places and states 0..2; the list's end pointer set after them."""
    start, w, h = A5 - 0x2892, c.r16(A5 - 0x5452), c.r16(A5 - 0x5450)
    c.w32(A5 - 0x2752, start + 16 * 4)
    for k in range(4):
        e = start + 16 * k
        for off, lim in ((0, 2 * w + 8), (2, 2 * h + 8), (4, 2 * w + 8), (6, 2 * h + 8)):
            c.w16(e + off, rng.randrange(lim))
        c.w16(e + 14, rng.choice((0, 1, 1, 2)))


def _sparks(c, rng):
    """Four sparks (A5-0x5302, 12 bytes): places in quarter pixels within the level, lives 0, 1..5
    or -1; the list's end pointer set after them."""
    start, w, h = A5 - 0x5302, c.r16(A5 - 0x5452), c.r16(A5 - 0x5450)
    c.w32(A5 - 0x545A, start + 12 * 4)
    for k in range(4):
        e = start + 12 * k
        for off, lim in ((0, 4 * w), (2, 4 * h), (4, 4 * w), (6, 4 * h)):
            c.w16(e + off, rng.randrange(lim))
        c.w16(e + 8, rng.choice((0, 1, 3, 5, 0xFFFF)))


# Routines whose inputs a function lays out (lists): synthetic, as FUZZ.
def _points(c, rng):
    """Three flying points (A5-0x40EE, 14 bytes: x, y, speed x, speed y, a live byte at +8) placed
    within the level with small speeds; the list's end pointer (A5-0x413C) after them."""
    start, w, h = A5 - 0x40EE, c.r16(A5 - 0x5452), c.r16(A5 - 0x5450)
    c.w32(A5 - 0x413C, start + 14 * 3)
    for k in range(3):
        e = start + 14 * k
        c.w16(e, rng.randrange(8, w - 8)); c.w16(e + 2, rng.randrange(8, h - 8))
        c.w16(e + 4, rng.randrange(-3, 4) & 0xFFFF); c.w16(e + 6, rng.randrange(-3, 4) & 0xFFFF)
        c.w8(e + 8, rng.choice((0, 1, 1)))
        if rng.random() < 0.2:
            c.w16(A5 - 0x53F6, rng.choice((0, 1, 0x8000)))


def _pieces(c, rng):
    """1..20 pieces laid out in their list (A5-0x4144 ->, 10 bytes; states 0..2 at +9, places
    around the level's edges too), their speed pairs (A5-0x4154 -> + 354), the count, the end
    and the every-other-call toggle (A5-0x3ebe) random; nothing when the lists are not there."""
    start, speeds = c.r32(A5 - 0x4144), c.r32(A5 - 0x4154)
    if not start or not speeds:
        return False
    w, h, n = c.r16(A5 - 0x5452), c.r16(A5 - 0x5450), rng.randrange(1, 21)
    dead = rng.random() < 0.3                   # all gone: 5:0x233e's other way
    c.w32(A5 - 0x4140, start + 10 * n)
    c.w16(A5 - 0x4114, n)
    c.w16(A5 - 0x3EBE, rng.choice((0, 0xFFFF, 1)))
    for k in range(n):
        e = start + 10 * k
        c.w16(e, rng.randrange(0, w + 4)); c.w16(e + 2, rng.randrange(0, h + 4))
        c.w8(e + 9, 0 if dead else rng.choice((0, 0, 1, 2)))
        c.w16(e + 4, rng.randrange(w)); c.w16(e + 6, rng.randrange(h))   # the last place (5:0x263e)
        c.w8(speeds + 354 + 2 * k, rng.randrange(256)); c.w8(speeds + 355 + 2 * k, rng.randrange(256))
    return True


def _span(c, rng):
    """A span (+0 first x, +4 last x; laid out below the stack, A0 at it) of up to 48 pixels on a
    random row (A5-0x5436); the level's colours map + 25428 / 25429 and the row's colour
    (A5-0x4628 [row]) taken from the shown bitmap's pixels there, so that some match."""
    if c.r16(A5 - 0x51AA) != 8:
        return False
    w, h = c.r16(A5 - 0x5452), c.r16(A5 - 0x5450)
    y, first = rng.randrange(h), rng.randrange(w)
    last = min(w - 1, first + rng.randrange(48))
    rec = (c.a[7] - 0x100) & 0xFFFFFFFF
    c.w16(rec, first); c.w16(rec + 4, last)
    c.a[0] = rec
    c.w16(A5 - 0x5436, y)
    row = c.r32(A5 - 0x1A96 + 4 * y)
    pick = lambda: c.r8(row + rng.randrange(first, last + 1)) if rng.random() < 0.8 else rng.randrange(256)  # noqa: E731
    m = c.r32(A5 - 0x5456)
    c.w8(m + 25428, pick()); c.w8(m + 25429, pick())
    c.w8(A5 - 0x4628 + y, rng.randrange(256))
    return True


def _angle(c, rng):
    """D0 a random word: angles in and far out of 0..719 (both normalising loops)."""
    c.d[0] = rng.getrandbits(32) if rng.random() < 0.3 else (c.d[0] & 0xFFFF0000) | (rng.randrange(-1500, 1500) & 0xFFFF)
    return True


def _seed(c, rng):
    """The random seed (A5-0x6f5e) random, 0 now and then (its 12345678)."""
    c.w32(A5 - 0x6F5E, 0 if rng.random() < 0.1 else rng.getrandbits(32))
    return True


def _queue(c, rng):
    """The span queue (A5-0x5252, 10 bytes) with 0..5 taken entries then a free one (+8 = 0xffff),
    A0 at a random 6-byte span laid out below the stack."""
    q, n = A5 - 0x5252, rng.randrange(6)
    for k in range(n):
        c.w16(q + 10 * k + 8, rng.choice((0, 1)))
    c.w16(q + 10 * n + 8, 0xFFFF)
    rec = (c.a[7] - 0x100) & 0xFFFFFFFF
    c.mem[rec:rec + 6] = rng.getrandbits(48).to_bytes(6, "big")
    c.a[0] = rec
    return True


def _near_object(c, rng):
    """The point (A5-0x5438 / -0x5436) near one of the level's ten objects (map + 8318, 0x698
    bytes; its place +72 / +74, -8..+48 of it), the object's state 0..4 now and then."""
    m = c.r32(A5 - 0x5456)
    o = m + 8318 + 0x698 * rng.randrange(10)
    if rng.random() < 0.3:
        c.w8(o + 12, rng.randrange(5))
    c.w16(A5 - 0x5438, (c.r16(o + 72) + rng.randrange(-8, 48)) & 0xFFFF)
    c.w16(A5 - 0x5436, (c.r16(o + 74) + rng.randrange(-8, 48)) & 0xFFFF)
    return True


def _line_ends(x, y, x1, y1, most=120) -> bool:
    sx, sy, dx, dy = (1 if x1 >= x else -1), (1 if y1 >= y else -1), abs(x1 - x), abs(y1 - y)
    err = 0 if dy else -1
    for _ in range(most + 1):
        if (x, y) == (x1, y1):
            return True
        if err < 0:
            err += dy; x += sx
        else:
            err -= dx; y += sy
    return False


def _line(c, rng):
    """D0-D3 two random points within 30 pixels of each other each way (a step moves x or y: up to
    120 points; the list holds 128 before running into its own variables), the high words random."""
    while True:                                  # keep lines whose walk ends (not all do)
        x, y = rng.randrange(40, 1000), rng.randrange(40, 1000)   # no wrap below 0: the compares are unsigned
        pts = (x, y, x + rng.randrange(-30, 31), y + rng.randrange(-30, 31))
        if _line_ends(*pts):
            break
    for k, v in enumerate(pts):
        c.d[k] = (rng.getrandbits(16) << 16) | (v & 0xFFFF)
    return True


def _block(c, rng):
    """The 32 x 32 block's place (A5-0x3e88 / -0x3e86) random within the level."""
    w, h = c.r16(A5 - 0x5452), c.r16(A5 - 0x5450)
    c.w16(A5 - 0x3E88, rng.randrange(1, w - 32)); c.w16(A5 - 0x3E86, rng.randrange(0, h - 32))
    return True


def _hud_piece(c, rng):
    """2:0x52e6's Pascal arguments pushed (piece 0..15, x 0..290, y in the HUD's rows); double
    size (A5-0x51ac) half the time; the Tiny-frame source (A5-0x585a = A5-0x1ef6) now and then,
    when A5-0x60a6 is set."""
    if c.r16(A5 - 0x544A) >= 300 or c.r16(A5 - 0x51AA) != 8:
        return False
    c.a[7] = (c.a[7] - 6) & 0xFFFFFFFF
    c.w16(c.a[7], rng.randrange(16)); c.w16(c.a[7] + 2, rng.randrange(0, 290))
    c.w16(c.a[7] + 4, 0xDA + rng.randrange(0, 24))
    c.w16(A5 - 0x51AC, rng.choice((0, 1)))
    if c.r32(A5 - 0x60A6) and rng.random() < 0.4:
        c.w16(A5 - 0x585A, c.r16(A5 - 0x1EF6))
    return True


def _world(c, rng):
    """The world (map + 7960) 0..11 (past 9: no case), the depth 8 or now and then 4 (with the
    first colour map + 7966 random)."""
    m = c.r32(A5 - 0x5456)
    c.w16(m + 7960, rng.randrange(12))
    if rng.random() < 0.2:
        c.w16(A5 - 0x51AA, 4); c.w16(m + 7966, rng.randrange(20))
    return True


def _icons(c, rng):
    """0..6 of the other icon (A5-0x6b2e), their colours random (A5-0x6b48), double size half the
    time."""
    if c.r16(A5 - 0x51AA) != 8 or not c.r32(A5 - 0x6AA6):
        return False
    c.w16(A5 - 0x6B2E, rng.randrange(7))
    for k in range(14):
        c.w8(A5 - 0x6B48 + k, rng.randrange(256))
    c.w16(A5 - 0x51AC, rng.choice((0, 1)))
    return True


def _file_objects(c, rng):
    """A5-0x3d5a 0xffff (the objects turned) most of the time."""
    c.w16(A5 - 0x3D5A, 0xFFFF if rng.random() < 0.8 else rng.getrandbits(16))
    return True


def _rope(c, rng):
    """The rope from the point (A5-0x5438 / -0x5436) to its end (A5-0x33c6 / -0x33c4), a walk that
    ends (_line_ends) within the level; its records into a scratch list below the stack
    (A5-0x33cc); A5-0x53e1 set now and then (nothing drawn)."""
    if c.r16(A5 - 0x51AA) != 8:
        return False
    w, h = c.r16(A5 - 0x5452), c.r16(A5 - 0x5450)
    while True:
        x, y = rng.randrange(40, w - 40), rng.randrange(40, h - 40)
        pts = (x, y, x + rng.randrange(-30, 31), y + rng.randrange(-30, 31))
        if _line_ends(*pts):
            break
    c.w16(A5 - 0x5438, pts[0]); c.w16(A5 - 0x5436, pts[1])
    c.w16(A5 - 0x33C6, pts[2]); c.w16(A5 - 0x33C4, pts[3])
    c.w32(A5 - 0x33CC, (c.a[7] - 0x800) & 0xFFFFFFFF)
    c.w8(A5 - 0x53E1, 1 if rng.random() < 0.1 else 0)
    return True


def _anchors(c, rng):
    """The rope's anchor stack (A5-0x2daa, 10 bytes: x, y, angle, side, length; 0..4 of them,
    A5-0x2dac) laid out near a random point, the swing (A5-0x29a8), the angle (A5-0x540a) near
    the last anchor's, the Tiny's point (A5-0x5440 / -0x543e) and the lengths random; places
    within 100 pixels (7:0x3fd2's square root loops for ever on squares near 0xffff)."""
    w, h = c.r16(A5 - 0x5452), c.r16(A5 - 0x5450)
    n = rng.randrange(5)
    c.w16(A5 - 0x2DAC, n)
    cx, cy = rng.randrange(100, max(101, w - 100)), rng.randrange(100, max(101, h - 100))
    last = rng.randrange(-0x5A00, 0x5A00)
    for k in range(n + 1):
        e = A5 - 0x2DAA + 10 * k
        c.w16(e, cx + rng.randrange(-40, 41)); c.w16(e + 2, cy + rng.randrange(-40, 41))
        last = rng.randrange(-0x5A00, 0x5A00)
        c.w16(e + 4, last & 0xFFFF); c.w16(e + 6, rng.choice((1, 0xFFFF)))
        c.w16(e + 8, rng.randrange(1, 120))
    c.w16(A5 - 0x540A, (last + rng.randrange(-0x800, 0x800)) & 0xFFFF)
    c.w16(A5 - 0x29A8, rng.choice((0, rng.randrange(-0x400, 0x400))) & 0xFFFF)
    c.w16(A5 - 0x5440, cx + rng.randrange(-40, 41)); c.w16(A5 - 0x543E, cy + rng.randrange(-40, 41))
    c.w16(A5 - 0x29B2, rng.randrange(1, 120))
    c.w16(A5 - 0x5858, rng.getrandbits(16)); c.w16(A5 - 0x29BC, rng.getrandbits(16))
    return True


def _points_step(c, rng):
    """5:0x2f92's state: the step (A5-0x40fc) 0..0x20 (0x20 a third of the time), a list of 1..6
    points (16 bytes; +6 the next place, +10 / +12 the place) below the stack (A5-0x51cc / -0x51c4),
    the first within the level (so that the block at step 0x20 has a start), the object
    re-placed at step 0x20 (A5-0x4160) the level's first when none."""
    if c.r16(A5 - 0x51AA) != 8:
        return False
    m = c.r32(A5 - 0x5456)
    w, h = (c.r16(m) << 4) & 0xFFFF, (c.r16(m + 2) << 4) & 0xFFFF
    if w < 80 or h < 80:
        return False
    c.w16(A5 - 0x40FC, 0x20 if rng.random() < 0.33 else rng.randrange(0x20))
    start, n = (c.a[7] - 0x400) & 0xFFFFFFFF, rng.randrange(1, 7)
    c.w32(A5 - 0x51CC, start); c.w32(A5 - 0x51C4, start + 16 * n)
    for k in range(n):
        e = start + 16 * k
        c.mem[e:e + 16] = rng.getrandbits(128).to_bytes(16, "big")
        inside = k == 0 or rng.random() < 0.7
        c.w16(e + 10, rng.randrange(40, w - 40) if inside else rng.getrandbits(16))
        c.w16(e + 12, rng.randrange(40, h - 40) if inside else rng.getrandbits(16))
    if not c.r32(A5 - 0x4160):
        c.w32(A5 - 0x4160, m + 8318)
    c.w16(A5 - 0x4158, rng.randrange(40, w - 40)); c.w16(A5 - 0x4156, rng.randrange(40, h - 40))
    return True


def _tiny_frame(c, rng):
    """7:0x1fd2's inputs random: the speeds (A5-0x542a / -0x5428), the frame counters (A5-0x3990
    0..8, A5-0x3986), the flags A5-0x53ec / -0x53e2 / -0x53e3 (mostly clear), now and then the
    state that hands over to 7:0x2f50 / 7:0x2e84 (A5-0x585a = 1, A5-0x53db = 1, A5-0x5402 = +-1)."""
    c.w16(A5 - 0x542A, rng.randrange(-0x200, 0x200) & 0xFFFF)
    c.w16(A5 - 0x5428, rng.randrange(-0x100, 0x200) & 0xFFFF)
    c.w16(A5 - 0x3990, rng.randrange(9)); c.w16(A5 - 0x3986, rng.randrange(0x100))
    for at in (A5 - 0x53EC, A5 - 0x53E2, A5 - 0x53E3):
        c.w8(at, 1 if rng.random() < 0.15 else 0)
    hand = rng.random() < 0.15
    c.w16(A5 - 0x585A, 1 if hand or rng.random() < 0.3 else 0)
    c.w8(A5 - 0x53DB, 1 if hand else rng.choice((0, 1)))
    c.w16(A5 - 0x5402, rng.choice((1, 0xFFFF)) if hand else rng.choice((0, 1, 0xFFFF, 2)))
    return True


def _tiny_turn(c, rng):
    """7:0x2e84 / 7:0x2f50's inputs: _tiny_frame's, the strip (A5-0x399a) one of the turns' steps
    or near them, A5-0x5434 around 4."""
    _tiny_frame(c, rng)
    c.w32(A5 - 0x399A, rng.choice((0x230B0, 0x230C0, 0x29EB0, 0x29EC0, 0x23070, 0x23080, 0x23090, 0x230A0, 0x5000)))
    c.w16(A5 - 0x5434, rng.randrange(-2, 9) & 0xFFFF)
    c.w16(A5 - 0x3986, rng.randrange(9))
    return True


def _tiny_idle(c, rng):
    """7:0x1eaa's inputs: _tiny_frame's, slow x speeds mostly, the strip one of the idle ones
    (0xf000, 0x14000, other), the frame 0..11, the rope's angle (A5-0x540c) random."""
    _tiny_frame(c, rng)
    if rng.random() < 0.7:
        c.w16(A5 - 0x542A, rng.randrange(-0x14, 0x14) & 0xFFFF)
    c.w32(A5 - 0x399A, rng.choice((0xF000, 0x14000, 0xC0, 0x5000)))
    c.w16(A5 - 0x3990, rng.randrange(12))
    c.w16(A5 - 0x540C, rng.getrandbits(16))
    return True


def _song(c, rng):
    """4:0x40a on the song loaded (A5-0x5ad6): its samples turned again, or (half the time, the
    markers cleared) turned for the first time."""
    song = c.r32(A5 - 0x5AD6)
    if not song:
        return False
    if rng.random() < 0.5:
        for k in range(31):
            c.w32(song + 20 + 30 * k, 0)
    return True


def _tiny_pieces(c, rng):
    """5:0x2392's inputs: the Tiny's place (A5-0x51bc / -0x51ba, 1/32 pixel) anywhere around the
    level, its frame pointer one of the sheet's frames (A5-0x5486 + 16 x 16 cells), the piece
    list below the stack when none."""
    w, h = c.r16(A5 - 0x5452), c.r16(A5 - 0x5450)
    c.w16(A5 - 0x51BC, (rng.randrange(-20, w + 20) * 32) & 0xFFFF)
    c.w16(A5 - 0x51BA, (rng.randrange(-20, h + 20) * 32) & 0xFFFF)
    sheet = c.r32(A5 - 0x5486)
    if sheet:
        c.w32(A5 - 0x3980, sheet + rng.randrange(8) * 16 + rng.randrange(4) * 16 * 320)
    if not c.r32(A5 - 0x4144):
        c.w32(A5 - 0x4144, (c.a[7] - 0x1000) & 0xFFFFFFFF)
    return True


def _ride(c, rng):
    """8:0x41b6's inputs: one of the level's objects made live (+12 = 1..3, +0 / +1 zero), its
    last move (+72 / +74 against +76 / +78) small, the Tiny's probe point (A5-0x51bc / 32 + 8,
    A5-0x51ba / 32 + 16 .. + 23) at the object's box corner (+76 / +78) give or take; the flags
    A5-0x53f6 / -0x53df / -0x53e2 / -0x53e1 mostly clear, A5-0x53ec any; the rope's speed,
    length and angle random."""
    m = c.r32(A5 - 0x5456)
    o = m + 8318 + 0x698 * rng.randrange(10)
    c.w8(o + 12, rng.randrange(1, 4)); c.w8(o, 0); c.w8(o + 1, 0)
    bx, by = c.r16(o + 76), c.r16(o + 78)
    c.w16(o + 72, (bx + rng.randrange(-3, 4)) & 0xFFFF); c.w16(o + 74, (by + rng.randrange(-3, 4)) & 0xFFFF)
    px, py = bx + rng.randrange(-4, 24), by + rng.randrange(-8, 24)
    c.w16(A5 - 0x51BC, ((px - 8) * 32) & 0xFFFF)
    c.w16(A5 - 0x51BA, ((py - 16 - rng.randrange(0, 8)) * 32) & 0xFFFF)
    c.w16(A5 - 0x53F6, 1 if rng.random() < 0.05 else 0)
    for at in (A5 - 0x53DF, A5 - 0x53E2, A5 - 0x53E1):
        c.w8(at, 1 if rng.random() < 0.08 else 0)
    c.w8(A5 - 0x53EC, rng.choice((0, 0, 1, 3)))
    c.w16(A5 - 0x5858, rng.getrandbits(16)); c.w16(A5 - 0x29B2, rng.randrange(1, 200))
    c.w16(A5 - 0x540A, rng.getrandbits(16))
    return True


def _fills(c, rng):
    """7:0x6e36's state: the fills on (A5-0x5412), each of the 10 a span on a random row within the
    level (or none, 0xffff), its limit / floor near, its amount -400..400 and counts mostly 0."""
    m = c.r32(A5 - 0x5456)
    w, h = c.r16(A5 - 0x5452), c.r16(A5 - 0x5450)
    c.w16(A5 - 0x5412, 0 if rng.random() < 0.1 else 1)
    for k in range(10):
        rec = m + 7998 + 8 * k if k < 5 else m + 25378 + 8 * (k - 5)
        if rng.random() < 0.2:
            c.w16(rec, 0xFFFF)
            continue
        x0 = rng.randrange(0, w - 40); y = rng.randrange(2, h - 2)
        c.w16(rec, x0); c.w16(rec + 2, y); c.w16(rec + 4, x0 + rng.randrange(1, 40))
        c.w16(rec + 6, y + rng.randrange(-2, 3))
        c.w16(A5 - 0x51EE + 2 * k, y + rng.randrange(-2, 3))
        ctl = A5 - 0x533E + 6 * k
        c.w16(ctl, rng.randrange(-400, 400) & 0xFFFF)
        c.w16(ctl + 2, rng.choice((0, 0, rng.randrange(40)))); c.w16(ctl + 4, rng.choice((0, 0, rng.randrange(40))))
    q = A5 - 0x5252
    for k in range(12):
        c.w16(q + 10 * k + 8, 0xFFFF)
    return True


def _picture(c, rng):
    """2:0x79b6's Pascal arguments pushed: a handle chain laid out below the stack to the level
    bitmap (its base through ->+2 ->->), 1..40 rows; double size (A5-0x116 = 640) half the time."""
    base = c.r32(A5 - 0x1A96)
    if not base or not c.r32(A5 - 0x5D90):
        return False
    rows = rng.randrange(1, 41)
    c.a[7] = (c.a[7] - 12) & 0xFFFFFFFF
    sp = c.a[7]
    chain = (sp - 0x200) & 0xFFFFFFFF            # p: +2 -> q; q -> r; r -> the pixels
    c.w32(chain + 2, chain + 8); c.w32(chain + 8, chain + 12); c.w32(chain + 12, base)
    c.w32(sp, chain); c.w16(sp + 8, rows)
    double = rng.random() < 0.5 and c.r32(A5 - 0x5D94)
    c.w32(A5 - 0x116, 640 if double else 320)
    return True


def _push(c, rng):
    """8:0x4e4e's inputs: A0 one of the level's objects moved a few pixels from its place (into the
    ground now and then), A2 a box (0, 0, 12..28, 12..28) laid out below the stack."""
    m = c.r32(A5 - 0x5456)
    o = m + 8318 + 0x698 * rng.randrange(10)
    for off in (72, 74):
        c.w16(o + off, (c.r16(o + off) + rng.randrange(-6, 7)) & 0xFFFF)
    box = (c.a[7] - 0x300) & 0xFFFFFFFF
    c.w16(box, 0); c.w16(box + 2, 0); c.w16(box + 4, rng.randrange(12, 29)); c.w16(box + 6, rng.randrange(12, 29))
    c.a[0], c.a[2] = o, box
    return True


def _fill_rects(c, rng):
    """7:0x7266's inputs: the 5 first fill records small rectangles within the level (or none),
    the colours map + 25428 / 25429 one of a pixel there, the level 2 or 15 now and then."""
    if c.r16(A5 - 0x51AA) != 8:
        return False
    m = c.r32(A5 - 0x5456)
    w, h = c.r16(A5 - 0x5452), c.r16(A5 - 0x5450)
    for k in range(5):
        rec = m + 7998 + 8 * k
        if rng.random() < 0.2:
            c.w16(rec, 0xFFFF)
            continue
        x, y = rng.randrange(0, w - 30), rng.randrange(0, h - 30)
        c.w16(rec, x); c.w16(rec + 2, y); c.w16(rec + 4, x + rng.randrange(-2, 24)); c.w16(rec + 6, y + rng.randrange(-2, 24))
    row = c.r32(A5 - 0x1A96 + 4 * rng.randrange(h))
    c.w8(m + 25428, rng.randrange(256)); c.w8(m + 25429, c.r8(row + rng.randrange(w)))
    if rng.random() < 0.1:
        c.w16(A5 - 0x544A, rng.choice((2, 0xF)))
    return True


def _tile(c, rng):
    """5:0x34c8 / 5:0x35a6's registers: a tile place in the sheet (D4 0..304, D5 0..184) and a
    place in the level (D2, D3) a tile from its edges; the high words random."""
    w, h = c.r16(A5 - 0x5452), c.r16(A5 - 0x5450)
    vals = (rng.randrange(0, h - 16), rng.randrange(0, 305), rng.randrange(0, 185))
    c.d[2] = (rng.getrandbits(16) << 16) | rng.randrange(0, w - 16)
    c.d[3] = (rng.getrandbits(16) << 16) | vals[0]
    c.d[4] = (rng.getrandbits(16) << 16) | vals[1]
    c.d[5] = (rng.getrandbits(16) << 16) | vals[2]
    return bool(c.r32(A5 - 0x5494))


def _find_run(c, rng):
    """7:0x6d3c's inputs: A1 a rectangle laid out below the stack within the level, the pattern
    (A5-0x673c) the long at a random place of the clean bitmap there (or random), often 4 bytes of
    one colour."""
    if c.r16(A5 - 0x51AA) != 8:
        return False
    w, h = c.r16(A5 - 0x5452), c.r16(A5 - 0x5450)
    x, y = rng.randrange(0, w - 64), rng.randrange(0, h - 24)
    rec = (c.a[7] - 0x300) & 0xFFFFFFFF
    c.w16(rec, x); c.w16(rec + 2, y); c.w16(rec + 4, x + rng.randrange(0, 48)); c.w16(rec + 6, y + rng.randrange(0, 20))
    c.a[1] = rec
    row = c.r32(A5 - 0xDD6 + 4 * (y + rng.randrange(0, 20)))
    b = c.r8(row + x + rng.randrange(0, 48))
    c.w32(A5 - 0x673C, (b * 0x01010101) if rng.random() < 0.7 else rng.getrandbits(32))
    return True


def _vslide(c, rng):
    """4:0xc76's inputs: the voice (A5-0x5acc) 0..3, its record's words +0 / +2 (sample nibbles,
    parameter) and volume (+18), the channel's volume (+8) random; no sample a quarter of the time."""
    v = rng.randrange(4)
    c.w16(A5 - 0x5ACC, v)
    rec, ch = A5 - 0x5B8E + 0x2E * v, A5 - 0x5BEE + 0x18 * v
    c.w16(rec, rng.getrandbits(16)); c.w16(rec + 2, rng.getrandbits(16))
    if rng.random() < 0.25:
        c.w8(rec, c.r8(rec) & 0x0F); c.w8(rec + 2, c.r8(rec + 2) & 0x0F)
    c.w16(rec + 18, (rng.getrandbits(8) << 8) | rng.randrange(0x48))
    c.w16(ch + 8, rng.getrandbits(16))
    return True


def _point(c, rng):
    """A point (A5-0x5438 / -0x5436) anywhere in or around the level."""
    w, h = c.r16(A5 - 0x5452), c.r16(A5 - 0x5450)
    c.w16(A5 - 0x5438, rng.randrange(-20, w + 20) & 0xFFFF)
    c.w16(A5 - 0x5436, rng.randrange(-20, h + 20) & 0xFFFF)
    return True


def _tile_both(c, rng):
    """5:0x3872's registers (it jumps into 5:0x3896): a place in the level (D2, D3) a tile from
    its edges, the high words random."""
    w, h = c.r16(A5 - 0x5452), c.r16(A5 - 0x5450)
    c.d[2] = (rng.getrandbits(16) << 16) | rng.randrange(0, w - 16)
    c.d[3] = (rng.getrandbits(16) << 16) | rng.randrange(0, h - 16)
    return bool(c.r32(A5 - 0x5494)) and c.r16(A5 - 0x51AA) == 8


def _icon_area(c, rng):
    """9:0xa84's inputs: double size (A5-0x51ac) and depth (A5-0x51aa: 8 or 4) each half the time."""
    c.w16(A5 - 0x51AC, rng.choice((0, 1)))
    c.w16(A5 - 0x51AA, rng.choice((8, 4)))
    return bool(c.r32(A5 - 0x5D90))


def _object_step(c, rng):
    """8:0x4aa4's inputs: A0 one of the level's objects, A1 an action record laid out below the
    stack (anchor 0..9, speed 0..8, kind 0..6), the object's anchor override (+102) mostly none,
    its count (+80) 0..6, the Tiny near."""
    m = c.r32(A5 - 0x5456)
    o = m + 8318 + 0x698 * rng.randrange(10)
    rec = (c.a[7] - 0x300) & 0xFFFFFFFF
    c.w16(rec + 4, rng.randrange(10)); c.w16(rec + 6, rng.randrange(9)); c.w8(rec + 8, rng.randrange(7))
    c.w16(o + 102, 0xFFFF if rng.random() < 0.8 else rng.randrange(10))
    c.w16(o + 80, rng.randrange(7))
    x, y = c.r16(o + 72), c.r16(o + 74)
    c.w16(A5 - 0x51BC, ((x + 8 + rng.randrange(-20, 21)) * 32) & 0xFFFF)
    c.w16(A5 - 0x51BA, ((y + 8 + rng.randrange(-20, 21)) * 32) & 0xFFFF)
    c.a[0], c.a[1] = o, rec
    return True


def _rope_records(c, rng):
    """7:0x50a2's inputs: 0..8 rope pixel records (A5-0x33ba, then longs every 5 bytes from
    A5-0x33b8, as 7:0x50a2 reads them) at addresses of the shown bitmap near one of the level's
    objects (its place +72 / +74), its move (+72 against +76) and +92 random; A5-0x35e0 mostly
    clear."""
    if c.r16(A5 - 0x51AA) != 8:
        return False
    m = c.r32(A5 - 0x5456)
    o = m + 8318 + 0x698 * rng.randrange(10)
    c.w8(o + 12, rng.randrange(1, 4)); c.w8(o, 0); c.w8(o + 1, 0)   # live (8:0x446c's test)
    w = c.r16(A5 - 0x5452)
    row0 = c.r32(A5 - 0x1A96)
    n = rng.randrange(9)
    c.w16(A5 - 0x33BA, n)
    for k in range(n):
        x, y = c.r16(o + 72) + rng.randrange(-4, 24), c.r16(o + 74) + rng.randrange(-4, 24)
        c.w32(A5 - 0x33B8 + 5 * k, (row0 + y * w + x) & 0xFFFFFFFF)
    if rng.random() < 0.5:
        c.w32(o + 76, c.r32(o + 72) ^ rng.choice((1, 0x10000)))
    c.w16(o + 92, rng.choice((0, 0, 1)))
    c.w8(A5 - 0x35E0, 1 if rng.random() < 0.1 else 0)
    c.w8(A5 - 0x53EC, 1)
    return True


def _text(c, rng):
    """5:0x4392's Pascal arguments pushed: a Pascal string (1..10 of letters, digits, ' ', '+',
    'I', 'i') laid out below the stack, x 0..240, y 0..180, the screen as the base, its row length."""
    if not c.r32(A5 - 0x3D98) or not c.r32(A5 - 0x5D90):
        return False
    text = bytes(rng.choice(b"ABCIYZaiy +09M") for _ in range(rng.randrange(1, 11)))
    sp = (c.a[7] - 20) & 0xFFFFFFFF
    s = (sp - 0x100) & 0xFFFFFFFF
    c.mem[s] = len(text); c.mem[s + 1:s + 1 + len(text)] = text
    c.a[7] = sp
    c.w32(sp, s); c.w16(sp + 4, rng.randrange(0, 240)); c.w16(sp + 6, rng.randrange(0, 180))
    c.w32(sp + 8, c.r32(A5 - 0x5D90)); c.w16(sp + 12, c.r32(A5 - 0x112) & 0xFFFF)
    return True


def _voice_record(c, rng):
    """4:0x1270 / 4:0x1354's inputs: the voice (A5-0x5acc) 0..3, its record's words +0 / +2 (sample
    nibbles; none a quarter of the time), +10, +14, +16, +31, +35 random, sample numbers 1..31."""
    v = rng.randrange(4)
    c.w16(A5 - 0x5ACC, v)
    rec = A5 - 0x5B8E + 0x2E * v
    sample = 0 if rng.random() < 0.25 else rng.randrange(1, 32)
    c.w8(rec, (sample & 0xF0) | rng.randrange(16)); c.w8(rec + 1, rng.getrandbits(8))
    c.w8(rec + 2, ((sample & 0xF) << 4) | rng.randrange(16)); c.w8(rec + 3, rng.getrandbits(8))
    c.w32(rec + 10, rng.getrandbits(32)); c.w16(rec + 14, rng.getrandbits(16)); c.w16(rec + 16, rng.getrandbits(16))
    c.w8(rec + 31, rng.getrandbits(8)); c.w8(rec + 35, rng.getrandbits(8))
    return bool(c.r32(A5 - 0x5AAE))


def _side_object(c, rng):
    """8:0x334a / 8:0x33ea's inputs: A0 one of the level's objects (live), A1 a record laid out below
    the stack whose box (+0x46: 0, 0, 8..32, 8..32), another object near it now and then."""
    m = c.r32(A5 - 0x5456)
    k = rng.randrange(10)
    o = m + 8318 + 0x698 * k
    rec = (c.a[7] - 0x300) & 0xFFFFFFFF
    c.w16(rec + 0x46, 0); c.w16(rec + 0x48, 0)
    c.w16(rec + 0x4A, rng.randrange(8, 33)); c.w16(rec + 0x4C, rng.randrange(8, 33))
    if rng.random() < 0.5:
        p = m + 8318 + 0x698 * ((k + 1) % 10)
        c.w8(p + 12, rng.randrange(1, 4)); c.w8(p, 0); c.w8(p + 1, 0)
        for off in (72, 74, 76, 78):
            c.w16(p + off, (c.r16(o + (72 if off in (72, 76) else 74)) + rng.randrange(-12, 13)) & 0xFFFF)
    c.a[0], c.a[1] = o, rec
    return c.r16(A5 - 0x51AA) == 8


def _password(c, rng):
    """3:0x1a2a's inputs: D3 any word (levels 0..400 mostly), D0-D2 random high words, A1 a buffer
    below the stack."""
    c.d[3] = (rng.getrandbits(16) << 16) | (rng.randrange(401) if rng.random() < 0.7 else rng.getrandbits(16))
    for k in range(3):
        c.d[k] = rng.getrandbits(32)
    c.a[1] = (c.a[7] - 0x200) & 0xFFFFFFFF
    return True


def _mask(c, rng):
    """8:0x1e6c's inputs: a rectangle (D0, D1, D3 1..24 wide, D6 1..24 high) within the level, the
    sheet's place (A5-0x2488 / -0x2486) within its 320 x 200, A4 a record below the stack."""
    w, h = c.r16(A5 - 0x5452), c.r16(A5 - 0x5450)
    c.d[0] = (rng.getrandbits(16) << 16) | rng.randrange(0, w - 30)
    c.d[1] = (rng.getrandbits(16) << 16) | rng.randrange(0, h - 30)
    c.d[3] = (rng.getrandbits(16) << 16) | rng.randrange(1, 25)
    c.d[6] = rng.randrange(1, 25)
    c.w16(A5 - 0x2488, rng.randrange(0, 290)); c.w16(A5 - 0x2486, rng.randrange(0, 170))
    c.a[4] = (c.a[7] - 0x200) & 0xFFFFFFFF
    return bool(c.r32(A5 - 0x51D6))


def _pieces_fall(c, rng):
    """5:0x21ae's inputs: _pieces, the line (A5-0x53f4) near the first piece's row, the waves'
    first index (A5-0x4124) random."""
    if not _pieces(c, rng):
        return False
    y = c.r16(c.r32(A5 - 0x4144) + 2)
    c.w16(A5 - 0x53F4, (y + rng.randrange(-4, 30)) & 0xFFFF)
    c.w16(A5 - 0x4124, rng.randrange(64))
    return True


def _portamento(c, rng):
    """4:0x88e's inputs: _voice_record, the note one of the table's (or not), the fine-tune 0..15."""
    _voice_record(c, rng)
    v = c.r16(A5 - 0x5ACC)
    rec = A5 - 0x5B8E + 0x2E * v
    table = c.r32(A5 - 0x5D20)
    if not table:
        return False
    if rng.random() < 0.8:
        note = c.r16(table + 2 * rng.randrange(0x24))
        c.w16(rec, (c.r16(rec) & 0xF000) | (note & 0xFFF))
    c.w8(rec + 18, rng.randrange(16))
    if rng.random() < 0.3:
        c.w16(rec + 16, c.r16(table + 2 * rng.randrange(0x24)))
    return True


def _tiny_flags(c, rng):
    """The frame choosers' flags: _tiny_frame's, A5-0x53d6..-0x53d9 (0..2), A5-0x248a (-1..3), the
    y speed low now and then, A5-0x3986 0..3 mostly."""
    _tiny_frame(c, rng)
    for at in (A5 - 0x53D6, A5 - 0x53D7, A5 - 0x53D8, A5 - 0x53D9):
        c.w8(at, rng.choice((0, 0, 1, 2)))
    c.w8(A5 - 0x248A, rng.randrange(-1, 4) & 0xFF)
    c.w16(A5 - 0x585A, rng.choice((0, 1, 4, 4)))
    if rng.random() < 0.5:
        c.w16(A5 - 0x5428, rng.randrange(-0x40, 0x40) & 0xFFFF)
    if rng.random() < 0.7:
        c.w16(A5 - 0x3986, rng.randrange(4) if rng.random() < 0.6 else rng.randrange(13))
    c.w16(A5 - 0x3990, rng.randrange(-1, 5) & 0xFFFF)
    return True


def _bounce(c, rng):
    """2:0x6406's list laid out below the stack: 1..6 points (14 bytes from the count's word) near a
    random rectangle, their speeds -6..6, the bounds after them."""
    base = (c.a[7] - 0x300) & 0xFFFFFFFF
    n = rng.randrange(1, 7)
    c.w16(base, n)
    x0, y0 = rng.randrange(0, 200), rng.randrange(0, 150)
    x1, y1 = x0 + rng.randrange(10, 100), y0 + rng.randrange(10, 80)
    for k in range(n):
        e = base + 2 + 14 * k
        c.mem[e:e + 14] = rng.getrandbits(112).to_bytes(14, "big")
        c.w16(e + 6, rng.randrange(x0 - 4, x1 + 5) & 0xFFFF); c.w16(e + 8, rng.randrange(y0 - 4, y1 + 5) & 0xFFFF)
        c.w16(e + 10, rng.randrange(-6, 7) & 0xFFFF); c.w16(e + 12, rng.randrange(-6, 7) & 0xFFFF)
    b = base + 2 + 14 * n + 6
    c.w16(b, x0); c.w16(b + 2, y0); c.w16(b + 4, x1); c.w16(b + 6, y1)
    c.a[0] = base
    return True


def _shadow_point(c, rng):
    """8:0xb3a's inputs: one of the level's objects made a candidate now and then (state 1..3, +1
    set, +0 = 1), the point near it, D1 random."""
    m = c.r32(A5 - 0x5456)
    o = m + 8318 + 0x698 * rng.randrange(10)
    if rng.random() < 0.6:
        c.w8(o + 12, rng.randrange(1, 4)); c.w8(o + 1, 1); c.w8(o, 1)
        w = c.r16(A5 - 0x53CC + 2 * c.r16(o + 86))
        box = o + (w - 0x10000 if w & 0x8000 else w) + 0x6DE
        c.w16(box, 0); c.w16(box + 2, rng.randrange(8)); c.w16(box + 4, rng.randrange(16, 40)); c.w16(box + 6, rng.randrange(16, 40))
    c.w16(A5 - 0x5438, (c.r16(o + 72) + rng.randrange(-4, 40)) & 0xFFFF)
    c.w16(A5 - 0x5436, (c.r16(o + 74) + rng.randrange(-4, 40)) & 0xFFFF)
    c.d[1] = rng.getrandbits(32)
    return True


def _sky_block(c, rng):
    """5:0x3448's registers: a 16 x 16 place within the level (D2, D3), depth 4 now and then."""
    w, h = c.r16(A5 - 0x5452), c.r16(A5 - 0x5450)
    c.d[2] = (rng.getrandbits(16) << 16) | rng.randrange(0, w - 16)
    c.d[3] = (rng.getrandbits(16) << 16) | rng.randrange(0, h - 16)
    row = c.r32(A5 - 0xDD6 + 4 * (c.d[3] & 0xFFFF))
    for _ in range(rng.randrange(0, 30)):           # colours 7 / 0x3e in the clean block
        c.w8(row + (c.d[2] & 0xFFFF) + rng.randrange(16) + rng.randrange(16) * c.r16(A5 - 0x5452), rng.choice((7, 0x3E)))
    if rng.random() < 0.1:
        c.w16(A5 - 0x51AA, 4)
    return True


def _blend(c, rng):
    """5:0x31a0's state: _points_step's point list, the step 0..0x20 (non-zero mostly), the blend
    table's weights 0..32, the four words random."""
    _points_step(c, rng)
    c.w16(A5 - 0x40FC, rng.randrange(0, 0x21))
    for k in range(0x20):
        c.w16(A5 - 0x422E + 4 * k, rng.randrange(33)); c.w16(A5 - 0x422E + 4 * k + 2, rng.getrandbits(16))
    for at in (A5 - 0x2458, A5 - 0x245E, A5 - 0x2456, A5 - 0x245C):
        c.w16(at, rng.getrandbits(16))
    return True


def _sample_volume(c, rng):
    """4:0x11c4's inputs: _voice_record, A5-0x5bfc the parameter's low nibble half the time."""
    _voice_record(c, rng)
    rec = A5 - 0x5B8E + 0x2E * c.r16(A5 - 0x5ACC)
    c.w8(A5 - 0x5BFC, c.r8(rec + 3) & 0xF if rng.random() < 0.5 else rng.randrange(16))
    return bool(c.r32(A5 - 0x5AAE))


def _spark_spawn(c, rng):
    """8:0x3a20's inputs: 0..5 entries of A5-0x5302 taken then a free one (or none), D0 / D1 a place,
    D2 the kind 0..4, the Tiny's point random."""
    n = rng.randrange(6)
    end = c.r32(A5 - 0x545A)
    for k in range(n):
        c.w16(A5 - 0x5302 + 12 * k + 8, rng.randrange(1, 5))
    if A5 - 0x5302 + 12 * n < end:
        c.w16(A5 - 0x5302 + 12 * n + 8, 0)
    c.d[0] = (rng.getrandbits(16) << 16) | rng.randrange(1000)
    c.d[1] = (rng.getrandbits(16) << 16) | rng.randrange(1000)
    c.d[2] = (c.d[2] & 0xFFFF0000) | rng.randrange(5)
    c.w16(A5 - 0x5408, rng.randrange(1000)); c.w16(A5 - 0x5406, rng.randrange(1000))
    return True


def _level_bytes(c, rng):
    """3:0xe2e's input: the level (A5-0x544a) 0..400 and its special ones."""
    c.w16(A5 - 0x544A, rng.choice((0x11, 0x1A, 0x43, 0x64, 0x65, rng.randrange(401))))
    return True


class Budget(Exception):
    """A direct call run past its budget (a push with no way out loops for ever, as the original)."""


# routines called straight with a budget on a routine they call: (that routine, the most calls)
BUDGET = {"f_8_4e4e": ("f_8_4fd0", 3000), "f_8_4aa4": ("f_8_4fd0", 6000)}

# routines called straight (a return address pushed) on a laid-out state, from the first host
# in PROVOKE, when no play here reaches them
DIRECT = {"f_5_22ae": _pieces, "f_5_233e": _pieces, "f_7_70fc": _span, "f_7_71aa": _span,
          "f_2_2b3a": _angle, "f_2_2b60": _angle, "f_2_2b88": _seed,
          "f_7_6fd8": _span, "f_7_7062": _span,
          "f_7_6b8c": _queue, "f_7_6ba6": _queue,
          "f_8_4068": _near_object,
          "f_7_5474": _line,
          "f_5_371e": _block,
          "f_2_52e6": _hud_piece,
          "f_7_3194": _world,
          "f_9_b6c": _icons,
          "f_8_20ce": _file_objects,
          "f_7_48b8": _rope,
          "f_7_3fd2": _anchors,
          "f_5_2f92": _points_step,
          "f_7_1fd2": _tiny_frame,
          "f_7_2e84": _tiny_turn, "f_7_2f50": _tiny_turn,
          "f_7_20ce": _tiny_frame, "f_7_23ec": _tiny_frame, "f_7_1eaa": _tiny_idle,
          "f_4_40a": _song,
          "f_5_2392": _tiny_pieces,
          "f_8_41b6": _ride,
          "f_7_6e36": _fills,
          "f_2_79b6": _picture,
          "f_8_4e4e": _push,
          "f_7_7266": _fill_rects,
          "f_5_34c8": _tile, "f_5_35a6": _tile,
          "f_5_263e": _pieces, "f_7_6d3c": _find_run,
          "f_4_c76": _vslide, "f_7_3660": _point,
          "f_5_3872": _tile_both, "f_9_a84": _icon_area,
          "f_8_4aa4": _object_step, "f_7_50a2": _rope_records,
          "f_5_4392": _text, "f_4_1270": _voice_record, "f_4_1354": _voice_record,
          "f_8_334a": _side_object, "f_8_33ea": _side_object,
          "f_3_1a2a": _password, "f_8_1e6c": _mask,
          "f_7_21ca": _tiny_frame, "f_7_2282": _tiny_frame, "f_7_233a": _tiny_frame,
          "f_4_88e": _portamento, "f_5_21ae": _pieces_fall, "f_2_6406": _bounce, "f_5_3448": _sky_block, "f_8_b3a": _shadow_point, "f_5_1c1a": _pieces, "f_5_31a0": _blend, "f_4_11c4": _sample_volume, "f_8_3a20": _spark_spawn, "f_3_e2e": _level_bytes, "f_5_20c6": _pieces,
          "f_7_24bc": _tiny_flags, "f_7_2552": _tiny_flags, "f_7_2634": _tiny_flags, "f_7_258e": _tiny_flags,
          "f_7_271a": _tiny_flags, "f_7_276a": _tiny_flags, "f_7_27ba": _tiny_flags, "f_7_280a": _tiny_flags, "f_7_285a": _tiny_flags, "f_7_28aa": _tiny_flags, "f_7_29f4": _tiny_flags, "f_7_2670": _tiny_flags, "f_7_28fa": _tiny_flags,
          "f_7_2a44": _tiny_flags, "f_7_2ae4": _tiny_flags, "f_7_2b34": _tiny_flags, "f_7_2b84": _tiny_flags, "f_7_2bd4": _tiny_flags,
          "f_7_2c84": _tiny_flags, "f_7_2cd4": _tiny_flags, "f_7_2d18": _tiny_flags, "f_7_2d5c": _tiny_flags, "f_7_2e0a": _tiny_flags}

# routines the plays here never reach: a caller run on a laid-out state (then the state back),
# so that the checked routine is called from inside it
PROVOKE = {"f_5_2f02": _points}

FUZZ_SETUP = {"f_7_64ee": _particles, "f_7_65fe": _particles, "f_8_3c62": _sparks, "f_8_3bc6": _sparks}
ROUTINES = ("f_8_182e", "f_8_19a4", "f_8_1b34", "f_8_1cb4", "f_7_4", "f_7_e4", "f_8_26e8", "f_8_2738", "f_8_2a7c", "f_8_2996", "f_8_4fd0", "f_8_4a2e", "f_7_6b36", "f_4_1936", "f_2_485a", "f_7_3fd2", "f_7_5d04", "f_7_6322", "f_7_5c12", "f_7_64ee", "f_7_65fe", "f_7_623e", "f_5_2f92", "f_2_45dc", "f_8_3c62", "f_4_5c6", "f_8_4c7c", "f_9_8bc", "f_8_2dd8", "f_8_446c", "f_8_4518", "f_7_610c", "f_8_3bc6", "f_2_4728", "f_2_47bc", "f_5_2d62", "f_5_2dc0", "f_2_69c4", "f_7_621e", "f_2_5726", "f_2_57fa", "f_2_58ce", "f_5_3684", "f_8_3f46", "f_8_1490", "f_8_870", "f_8_14b6", "f_8_15ae", "f_7_469a", "f_7_3126", "f_4_aae", "f_4_1114", "f_5_22ae", "f_5_233e", "f_7_70fc", "f_7_71aa", "f_2_2b3a", "f_2_2b60", "f_2_2b88", "f_7_6fd8", "f_7_7062", "f_7_6b8c", "f_7_6ba6", "f_4_960", "f_8_4068", "f_7_5474", "f_5_371e", "f_2_52e6", "f_7_3194", "f_9_b6c", "f_7_48b8", "f_8_20ce", "f_7_1fd2", "f_7_2e84", "f_7_2f50", "f_7_20ce", "f_7_23ec", "f_7_1eaa", "f_4_40a", "f_5_2392", "f_8_41b6", "f_7_6e36", "f_2_79b6", "f_8_4e4e", "f_7_7266", "f_5_34c8", "f_5_35a6", "f_5_263e", "f_7_6d3c", "f_4_c76", "f_7_3660", "f_5_3896", "f_9_a84", "f_8_4aa4", "f_7_50a2", "f_5_4392", "f_4_1270", "f_4_1354", "f_8_334a", "f_8_33ea", "f_3_1a2a", "f_8_1e6c", "f_7_21ca", "f_7_2282", "f_7_233a", "f_4_88e", "f_5_21ae", "f_7_24bc", "f_7_2552", "f_7_2634", "f_7_258e", "f_7_271a", "f_7_276a", "f_7_27ba", "f_7_280a", "f_7_285a", "f_7_28aa", "f_7_29f4", "f_7_2670", "f_7_28fa", "f_7_2a44", "f_7_2ae4", "f_7_2b34", "f_7_2b84", "f_7_2bd4", "f_7_2c84", "f_7_2cd4", "f_7_2d18", "f_7_2d5c", "f_7_2e0a", "f_8_45a0", "f_8_4984", "f_8_479e", "f_2_6406", "f_5_3448", "f_8_b3a", "f_5_1c1a", "f_5_20c6", "f_5_31a0", "f_4_11c4", "f_8_3a20", "f_3_e2e")


def state(c):
    return bytes(c.mem), list(c.d), list(c.a), (c.fx, c.fn, c.fz, c.fv, c.fc)


def restore(c, st):
    c.mem[:] = st[0]
    c.d, c.a = list(st[1]), list(st[2])
    c.fx, c.fn, c.fz, c.fv, c.fc = st[3]


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("edition")
    ap.add_argument("levels", type=int, nargs="+")
    ap.add_argument("--frames", type=int, default=300)
    ap.add_argument("--fuzz", type=int, default=0, help="for the routines in FUZZ, also N trials per "
                    "checked call from the same state with their inputs random (then the state back)")
    ap.add_argument("--provoke", type=int, default=0, help="for the callers in PROVOKE, N runs per "
                    "frame on a laid-out state before the real one (the state back after each)")
    ap.add_argument("--direct-only", default="", help="with --provoke, call straight only these "
                    "routines of DIRECT (comma-separated names)")
    ap.add_argument("--fuzz-only", default="", help="fuzz only these routines (comma-separated names)")
    ap.add_argument("--every", type=int, default=0, help="beyond --limit, still check one call in N "
                    "(spreads the checks over the whole run)")
    ap.add_argument("--keys", default=KEYS, help="the key script (tools/emu/game.py's syntax)")
    ap.add_argument("--limit", type=int, default=300, help="calls checked per routine and level (the "
                    "rest run the rewrite alone: boot.py --native checks every frame against the original)")
    a = ap.parse_args()
    import frame
    generated = {n: getattr(frame, n) for n in ROUTINES}
    objects.install(frame)
    tiny.install(frame)
    behaviour.install(frame)
    sound.install(frame)
    native = {n: getattr(frame, n) for n in ROUTINES}
    total, bad = {n: 0 for n in ROUTINES}, 0
    flags_only = {n: 0 for n in ROUTINES}
    fuzzed = {n: 0 for n in ROUTINES}
    import random
    rng = random.Random(1)
    wrote = {n: 0 for n in ROUTINES}

    per_level = {n: 0 for n in ROUTINES}

    def checked(name):
        def run(c):
            nonlocal bad
            per_level[name] += 1
            if per_level[name] > a.limit and not (a.every and per_level[name] % a.every == 0):
                total[name] += 1
                return native[name](c)
            before = state(c)
            fuzz = (name in FUZZ or name in FUZZ_SETUP) and (not a.fuzz_only or name in a.fuzz_only.split(","))
            for _ in range(a.fuzz if fuzz else 0):
                for addr, size in FUZZ.get(name, []):
                    c.mem[addr:addr + size] = rng.getrandbits(8 * size).to_bytes(size, "big")
                if name in FUZZ_SETUP:
                    FUZZ_SETUP[name](c, rng)
                trial = state(c)
                generated[name](c)
                want_t = state(c)
                restore(c, trial)
                native[name](c)
                got_t = state(c)
                fuzzed[name] += 1
                if got_t[:3] != want_t[:3]:
                    nonlocal bad
                    bad += 1
                    if bad <= 5:
                        diff = [i for i in range(len(want_t[0])) if want_t[0][i] != got_t[0][i]][:8]
                        print(f"  {name} fuzzed: memory {[(hex(i), want_t[0][i], got_t[0][i]) for i in diff]}"
                              f" d {want_t[1] == got_t[1]} a {want_t[2] == got_t[2]}")
                restore(c, before)
            generated[name](c)
            want = state(c)
            restore(c, before)
            native[name](c)
            got = state(c)
            total[name] += 1
            lo, hi = (before[2][7] - 0x100) & 0xFFFFFFFF, before[2][7] + 4      # the stack the call used
            if want[0][:lo] != before[0][:lo] or want[0][hi:] != before[0][hi:]:
                wrote[name] += 1
            if got[:3] == want[:3] and got[3] != want[3]:
                # flags only: gen.py computes a flag only where it is read, so the generated
                # code's dead flags are not the original's; the rewrite's are (boot.py --native
                # plays it against the original, where a live one would show)
                flags_only[name] += 1
                restore(c, want)
                return
            if got != want:
                bad += 1
                restore(c, want)                 # go on from the generated result
            if got != want and bad <= 5:
                diff = [i for i in range(len(want[0])) if want[0][i] != got[0][i]][:8]
                print(f"  {name} call {total[name]}: memory {[(hex(i), want[0][i], got[0][i]) for i in diff]}"
                      f" d {want[1] == got[1]} a {want[2] == got[2]} flags {want[3]} / {got[3]}"
                      f" regs {[(k, hex(w), hex(g)) for k, (w, g) in enumerate(zip(want[1] + want[2], got[1] + got[2])) if w != g]}"
                      f" sp {before[2][7]:#x}")
        return run

    for name in ROUTINES:
        setattr(frame, name, checked(name))
    for host, setup in PROVOKE.items():
        def provoked(c, real=getattr(frame, host), setup=setup):
            for _ in range(a.provoke):
                before = state(c)
                setup(c, rng)
                real(c)
                restore(c, before)
                for name, lay in DIRECT.items():
                    if a.direct_only and name not in a.direct_only.split(","):
                        continue
                    before = state(c)
                    if lay(c, rng):
                        c.a[7] = (c.a[7] - 4) & 0xFFFFFFFF
                        c.w32(c.a[7], 0)
                        inner = BUDGET.get(name)
                        if inner:
                            real_inner, left = getattr(frame, inner[0]), [inner[1]]

                            def counted(c, real_inner=real_inner, left=left):
                                left[0] -= 1
                                if left[0] < 0:
                                    raise Budget
                                return real_inner(c)
                            setattr(frame, inner[0], counted)
                        try:
                            getattr(frame, name)(c)
                        except Budget:
                            pass
                        finally:
                            if inner:
                                setattr(frame, inner[0], real_inner)
                    restore(c, before)
            return real(c)
        setattr(frame, host, provoked)
    for addr, fn in list(frame.TABLE.items()):   # dispatch's table (callbacks, VBL tasks) too
        frame.TABLE[addr] = getattr(frame, fn.__name__, fn)
    for level in a.levels:
        keys = game.parse_keys(a.keys)
        for n in per_level:
            per_level[n] = 0
        c, glue = boot.boot_port(a.edition, level, keys, None)
        c.dispatch = frame.dispatch
        c.on_trap, c.on_stub, c.trap_log, glue.q_log = glue.trap, glue.stub, None, None
        for f in range(a.frames):
            c.keymap = boot.keymap_of(keys(f))
            frame.f_3_812(c)
            if boot.level_over(c):
                break
        print(f"level {level}: {f + 1} frames, calls {total}, {bad} differing "
              f"(memory and registers, up to {a.limit} calls a routine checked here); flags only: "
              f"{sum(flags_only.values())}", flush=True)
        print(f"  checked calls that wrote memory (beside their stack): {wrote}", flush=True)
        print(f"  flags only, by routine: { {k: v for k, v in flags_only.items() if v} }", flush=True)
        if behaviour.PATHS or objects.PATHS:
            print(f"  ways taken: {dict(sorted((behaviour.PATHS + objects.PATHS).items()))}", flush=True)
        if a.fuzz:
            print(f"  fuzzed trials: { {k: v for k, v in fuzzed.items() if v} }", flush=True)
    return 1 if bad else 0


if __name__ == "__main__":
    sys.exit(main())
