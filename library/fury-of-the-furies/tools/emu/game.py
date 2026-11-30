#!/usr/bin/env python3
"""Run the original game's level code on a 68040 (Unicorn): setup_level and play_level, frame by frame.

    nix-shell --run 'python3 tools/emu/game.py mac-1.1 0 --frames 120 --keys "R*60,R+S*20"'

Everything that runs is the application's own code, with these exceptions, each a stand-in for
the Macintosh around it, not for the game:
  - the jump table above A5 is the "loaded" form (entry = offset word, JMP abs.l to the segment),
    all segments resident (what the Segment Loader would make of it);
  - open_data_file / close_data_file (9:0x7d2 / 9:0x7ec, which wrap every load) return at once, and
    load_data_resource (CODE 9:0x47a) is high-level-emulated from the extracted data-fork
    resources, with the routine's own semantics (formats/DATA_RESOURCE_FILE.md): the game's data
    file and its in-memory map are not set up because start-up (3:0x11d8) is not run;
  - the save file is absent too: open / close_save_file (6:0x1014 / 6:0x101e) return at once, the
    saved state QSTT 128 is read from the game data by the load_data_resource HLE, and
    write_data_resource (9:0x65a) writes nothing;
  - the menu built from the saved games (3:0x2a14) is not built: no Menu Manager;
  - open_preferences (6:0xeba) returns at once: there is no preferences file, so the settings are
    read (6:0x102a) from the application's own PREF 128, as on a first launch;
  - start-up (3:0x11d8) runs, then the "New game" path, setup_level, at the chosen level; the
    screens that wait for the player return at once: play_cutscenes (10:0x1f22), title_screen
    (10:0x5b9a), planet_map_screen (10:0x4eca), the level name message (10:0x130a);
  - the screen globals 2:0x67e0 sets at start-up (A5-0x10a base, -0x112 row bytes, -0x116 width,
    -0x10e height) describe a 640 x 480 8-bit screen buffer;
  - new_offscreen (2:0x616e) is high-level-emulated with its contract (a colour port with an 8-bit
    pixel buffer), instead of emulating windows, ports and graphics devices;
  - Toolbox and OS traps are emulated from TRAPS below: memory traps for real, drawing, window,
    palette and sound traps as no-ops popping their Pascal arguments, _GetKeys from --keys,
    _TickCount from the frame count; any other trap stops the run with its name;
  - time runs in slices of SLICE_BLOCKS blocks per 1/60 s; between slices Ticks advances and the VBL
    tasks the game installed (_VInstall) run as the system runs them (registers and the CCR kept,
    the CCR read and set by MOVE from / to CCR: Unicorn's SR has no condition codes);
    the Time Manager (_InsTime / _PrimeTime / _RmvTime) measures that time, 16,667 us a tick;
  - _SetEntries is recorded (Game.colours), the colours the screen shows;
  - CMP2 / CHK2 (68020), which Unicorn lacks, are emulated on its illegal-instruction exception;
  - $A0BD after q_unpack writes its decoder: Unicorn's translated code for that buffer is dropped;
  - at each pass through 3:0xdf2 (the end of play_level's frame) the Tiny's state is recorded.

--keys: comma-separated steps KEYS*FRAMES, KEYS letters: L R U D (keypad 4 6 8 2) S (space),
'-' none. Output: a JSON trace per frame (position in 1/32 px, velocities, form, strip, frame).
"""

from __future__ import annotations

import argparse
import json
from typing import Callable
import struct
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from mac68k import A5, ROOT, Mac68k, STACK_TOP, STOP  # noqa: E402
from unicorn import UC_HOOK_BLOCK, UC_HOOK_CODE, UC_HOOK_INTR, UcError  # noqa: E402
from unicorn.m68k_const import (UC_M68K_REG_A0, UC_M68K_REG_A1, UC_M68K_REG_A5, UC_M68K_REG_A6,  # noqa: E402
                                UC_M68K_REG_A7, UC_M68K_REG_D0, UC_M68K_REG_D1, UC_M68K_REG_PC,
                                UC_M68K_REG_SR)

KEYCODES = {"L": 0x56, "R": 0x58, "U": 0x5B, "D": 0x54, "S": 0x31}


def enter_level(level: int, w8, w16) -> None:
    """What is written between start-up and setup_level to start at a level (both machines,
    tools/port68k/boot.py, and godot/original/compat/mac.gd do the same): the level word
    A5-0x544a. setup_level (3:0x141a) chooses the music on entry, 9:0xf02: QMOD id =
    table[level / 10] (A5-0x6b5c, 10 words, worlds 0..9; 2 from level 300 on), when the music
    preference A5-0x519f is on (CONFIRMED). Levels 100..299 are only entered from a level's exit,
    inside setup_level's loop, which keeps the music playing (CONFIRMED, 3:0xd78 and 3:0x1540..
    0x15d6); nothing enters setup_level there from outside (INFERRED: a new game starts at 0, saves
    keep levels below 0x51). Started there directly, the table is read past its end (id 0x9999,
    missing, then q_unpack decodes nothing forever). So for those levels the music preference is
    off, a state the player can set (CODE 6:0x1367); sound is not emulated anyway."""
    w16(A5 - 0x544A, level)
    if 100 <= level < 300:
        w8(A5 - 0x519F, 0)


class FrameLimit(Exception):
    pass


class Game:
    def __init__(self, edition: str, level: int, title: bool = False):
        self.m = m = Mac68k(edition)
        self.uc = m.uc
        ex = ROOT / "sources" / "extracted" / edition
        self.ex = ex
        code0 = (ex / "CODE" / "0.bin").read_bytes()
        jt_size, jt_a5 = struct.unpack_from(">II", code0, 8)
        table = bytearray(code0[16:16 + jt_size])
        for i in range(0, jt_size, 8):                       # loaded form: JMP abs.l
            off, _, seg, _ = struct.unpack_from(">HHHH", table, i)
            struct.pack_into(">HHI", table, i, off, 0x4EF9, m.segment(seg) + off + 4)
        self.uc.mem_write(A5 + jt_a5, bytes(table))
        self.records = {(r["type"], r["id"]): r for r in json.loads((ex / "datafork_resources.json").read_text())}
        self.trace: list[dict] = []
        self.frames = 0
        self.max_frames = 0
        self.keys_for_frame = lambda f: ""
        self.unknown: set[str] = set()
        names = json.loads((ROOT / "tools" / "ghidra" / "mac_traps.json").read_text())["traps"]
        self.trap_names = {int(k, 16): v[0] for k, v in names.items()}
        # Handlers by trap word: a handler is found under any name Traps.a gives that word, and
        # under the trap's other spellings (SetItmMark / SetItemMark...) via ALIASES.
        self.by_word: dict[int, Callable] = {}
        for k, vs in names.items():
            for n in vs:
                h = TRAPS.get(n) or TRAPS.get(ALIASES.get(n, ""))
                if h:
                    self.by_word[int(k, 16)] = h
                    break
        self.intr_hook = self.uc.hook_add(UC_HOOK_INTR, self._intr)
        self.hle = {m.segment(9) + 0x47a: self._load_data_resource,
                    m.segment(9) + 0x7d2: self.rts,           # open_data_file: served by the HLE
                    m.segment(9) + 0x7ec: self.rts,           # close_data_file
                    m.segment(2) + 0x616e: self._new_offscreen,
                    m.segment(10) + 0x4eca: self.rts,         # planet_map_screen: an interlude, skipped
                    m.segment(10) + 0x130a: self.rts,         # level name message, waits for a key: skipped
                    m.segment(10) + 0x1f22: self.rts,         # play_cutscenes: skipped
                    m.segment(6) + 0xeba: self.rts,           # open_preferences: none; PREF from the app
                    m.segment(3) + 0x2a14: self.rts,          # build_saved_games_menu: menus not emulated
                    m.segment(6) + 0x1014: self.rts,          # open_save_file: none
                    m.segment(6) + 0x101e: self.rts,          # close_save_file
                    m.segment(9) + 0x65a: self._write_nothing,  # write_data_resource (saves): dropped
                    m.segment(10) + 0x5b9a: self.rts,         # title_screen: waits for the player, skipped
                    m.segment(3) + 0xdf2: self._frame_end}
        if title:                       # the title screen runs (it goes on by itself after 620 _Delay
            del self.hle[m.segment(10) + 0x5b9a]     # turns, or on a key or click: 6:0x168e)
        for a in self.hle:
            self.uc.hook_add(UC_HOOK_CODE, self._hle_hook, begin=a, end=a)
        self.ticks = 0
        self.progress = 0
        self.func_starts: dict[int, list] = {}
        fpath = ROOT / "sources" / "CODE" / edition / "functions.json"
        if fpath.exists():
            for k, f in json.loads(fpath.read_text()).items():
                self.func_starts.setdefault(f["segment"], []).append((int(f["entry"], 16), k))
            for v in self.func_starts.values():
                v.sort()
        self.rand_seed = 1
        self.gestalt_asked: set[str] = set()
        self.window_palette = 0
        self.vbl_tasks: list[int] = []
        self.sound = SoundManager(self)                  # the Sound Manager: channels, double buffers
        self.time_tasks: dict[int, tuple | None] = {}
        self.colours: list[tuple[int, int, int]] = [(0, 0, 0)] * 256
        self.pending_vbl = 0
        self.app_handles: dict = {}
        self.menu_choices: list[tuple[int, int]] = []    # the player's actions (events and dialogs)
        self.dialog_answers: list[dict] = []
        self.menu_down = False
        self.clicks = 0                                 # the player's clicks not yet seen by _Button
        self.dialogs: dict[int, dict] = {}
        self.res_error = 0
        self.level = level

    # helpers ---------------------------------------------------------------------------
    def r16(self, a: int) -> int:
        return struct.unpack(">h", self.uc.mem_read(a, 2))[0]

    def w8(self, a: int, v: int) -> None:
        self.uc.mem_write(a, bytes([v & 0xFF]))

    def w16(self, a: int, v: int) -> None:
        self.uc.mem_write(a, struct.pack(">H", v & 0xFFFF))

    def r32(self, a: int) -> int:
        return struct.unpack(">I", self.uc.mem_read(a, 4))[0]

    def w32(self, a: int, v: int) -> None:
        self.uc.mem_write(a, struct.pack(">I", v & 0xFFFFFFFF))

    def pop_pascal(self, sizes: list[int]) -> list[int]:
        return self.m.pascal_args(self.uc, sizes)

    def set_result(self, size: int, v: int) -> None:
        sp = self.uc.reg_read(UC_M68K_REG_A7)
        if size == 2:
            self.w16(sp, v)
        elif size == 4:
            self.w32(sp, v)
        elif size == 1:
            self.uc.mem_write(sp, bytes([v & 0xFF]))

    after_game = False                  # when setup_level returns (a game over): main's event loop

    MAIN_CALLS_STARTUP = 0x132148       # main's jsr 3:0x11d8

    def run_main(self, max_ticks: int, on_startup=None, on_end=None, new_game: bool = False) -> None:
        """The program from main (3:0x20ee): its initialisation (the Toolbox's, A5-0x5142 / -0x5144
        for its event loop, the menu bar), start-up (title included unless skipped) as main calls
        it, then the level chosen: setup_level, called from main's stack in place of the menu
        command that would call it (3:0x2cd2: a new game, after its dialogs). When setup_level
        returns (a game over) and after_game is set, main goes on at its event loop (0x214c), as
        after that menu command: no events are emulated, so its idle turns (10:0x100c: a text,
        then the demo) until its quit flag. on_startup / on_end: called at those two points.
        new_game: no level chosen here; main's event loop runs at once, and the player's actions
        given (menu_choices, dialog_answers: New game, a name) start the game as on a Mac."""
        self.run_call(3, 0x20ee, 3_000, until=self.MAIN_CALLS_STARTUP)
        self.run_call(3, 0x11d8, 3_000, stack="push")                                  # start-up
        if on_startup:
            on_startup()
        if new_game:
            self.run_call(3, 0x214c, max_ticks, stack="jump")                         # main's event loop
            return
        enter_level(self.level, self.w8, self.w16)
        self.run_call(3, 0x141a, max_ticks, stack="push")                             # setup_level
        if on_end:
            on_end()
        if self.after_game:
            self.run_call(3, 0x214c, max_ticks, stack="jump")                         # main goes on

    def pass_ticks(self, n: int) -> int:
        """n ticks pass inside a trap (_Delay, _WaitNextEvent): their VBL tasks run after it."""
        self.ticks += n
        self.w32(0x16A, self.ticks)
        self.pending_vbl += n
        if self.idle_time and self._slicing and n:
            self._vbl_stop = True                       # run them right after the trap, as the port
            self.uc.emu_stop()
        return self.ticks

    def rts(self) -> None:
        sp = self.uc.reg_read(UC_M68K_REG_A7)
        self.uc.reg_write(UC_M68K_REG_PC, self.r32(sp))
        self.uc.reg_write(UC_M68K_REG_A7, sp + 4)

    # HLE: the game's data resources -----------------------------------------------------
    def _load_data_resource(self) -> None:
        """9:0x47a with its own semantics: type at 4(sp), id at 8(sp) (C convention, caller pops)."""
        sp = self.uc.reg_read(UC_M68K_REG_A7)
        typ = bytes(self.uc.mem_read(sp + 4, 4)).decode("mac_roman")
        rid = self.r16(sp + 8)
        self.w16(A5 - 0x6d6e, 0)
        rec = self.records.get((typ, rid))
        if rec is None:
            self.w16(A5 - 0x6d6e, 5)
            self.uc.reg_write(UC_M68K_REG_D0, 0)
            return self.rts()
        payload = (self.ex / rec["payload"]).read_bytes()
        self.w32(A5 - 0x6d6c, len(payload))
        dest_h, dest_p = self.r32(A5 - 0x6c80), self.r32(A5 - 0x6c7c)
        if dest_h:
            self.uc.mem_write(self.r32(dest_h), payload)
            result = dest_h
        elif dest_p:
            self.uc.mem_write(dest_p, payload)
            result = dest_p
        else:
            result = self.m.new_handle(len(payload))
            self.uc.mem_write(self.r32(result), payload)
        self.w32(A5 - 0x6c86, result)
        self.uc.reg_write(UC_M68K_REG_D0, result)
        self.rts()

    def _new_offscreen(self) -> None:
        """2:0x616e new_offscreen(Rect *r) -> CGrafPtr, with its own contract (disassembly
        0x616e..0x62ea): a 0x6c-byte colour port whose PixMap (port +2, a handle) has baseAddr a
        buffer of rowBytes * height + 0x400 bytes, rowBytes = ceil(width * 8 / 16) * 2 | 0x8000
        (an 8-bit device), bounds = the rectangle moved to (0, 0), pixelSize (+0x20) 8; portRect and
        the visible region's bottom / right set to the size. Windows and GDevices are not emulated."""
        sp = self.uc.reg_read(UC_M68K_REG_A7)
        r = self.r32(sp + 4)
        top, left, bottom, right = (self.r16(r + 2 * k) for k in range(4))
        w, h = right - left, bottom - top
        row_bytes = ((w * 8 + 15) // 16) * 2
        m = self.m
        port = m.new_ptr(0x6C)
        pixmap_h = m.new_handle(50)
        pm = self.r32(pixmap_h)
        base = m.new_ptr(row_bytes * h + 0x400)
        self.w32(pm, base)
        self.w16(pm + 4, row_bytes | 0x8000)
        for k, v in enumerate((0, 0, h, w)):
            self.w16(pm + 6 + 2 * k, v)
        self.w16(pm + 0x20, 8)
        self.w32(port + 2, pixmap_h)
        rgn_h = m.new_handle(10)
        rgn = self.r32(rgn_h)
        self.w16(rgn, 10)
        self.w16(rgn + 6, h)
        self.w16(rgn + 8, w)
        self.w32(port + 0x18, rgn_h)
        self.w16(port + 0x14, h)
        self.w16(port + 0x16, w)
        self.uc.reg_write(UC_M68K_REG_D0, port)
        self.rts()

    def _write_nothing(self) -> None:
        self.uc.reg_write(UC_M68K_REG_D0, 0)
        self.rts()

    def _frame_end(self) -> None:
        g = lambda off: self.r16(A5 + off)  # noqa: E731
        self.trace.append({"frame": self.frames, "x": g(-0x51bc) & 0xFFFF, "y": g(-0x51ba) & 0xFFFF,
                           "vx": g(-0x542a), "vy": g(-0x5428), "form": g(-0x585a),
                           "strip": self.r32(A5 - 0x399a), "anim_frame": g(-0x3990),
                           "keys": self.keys_for_frame(self.frames)})
        self.frames += 1
        if self.frames >= self.max_frames:
            raise FrameLimit()

    def _hle_hook(self, uc, address, size, _user) -> None:
        fn = self.hle.get(address)
        if fn:
            fn()

    # traps -------------------------------------------------------------------------------
    def _intr(self, uc, intno, _user) -> None:
        pc = uc.reg_read(UC_M68K_REG_PC)
        if intno == 4 and self._cmp2(pc):
            return
        if intno != 10:
            raise RuntimeError(f"exception {intno} at {pc:#x}")
        word = struct.unpack(">H", uc.mem_read(pc, 2))[0]
        name, handler = self.trap_handler(word)
        if handler is None:
            self.unknown.add(name)
            raise RuntimeError(f"unemulated trap {name} (${word:04X}) at {pc:#x}")
        handler(self, word)
        if uc.reg_read(UC_M68K_REG_PC) == pc:                # handlers that do not jump
            uc.reg_write(UC_M68K_REG_PC, pc + 2)

    def trap_handler(self, word: int):
        """(name, handler) of a trap word: its own entry, else, for an OS trap (bit 11 clear),
        the word with its flag bits cleared (0x0600: the immediate / clear bits). A Toolbox
        word is never masked: 0xAA52 & 0xF8FF would be another trap (0xA852 HideCursor)."""
        if word & 0x0800:
            name = self.trap_names.get(word) or f"_Trap_{word:04X}"
            return name, self.by_word.get(word) or TRAPS.get(name)
        name = self.trap_names.get(word) or self.trap_names.get(word & 0xF8FF) or f"_Trap_{word:04X}"
        handler = (self.by_word.get(word) or self.by_word.get(word & 0xF8FF) or self.by_word.get(word & 0xFBFF)
                   or TRAPS.get(name))
        return name, handler

    def _cmp2(self, pc: int) -> bool:
        """CMP2 / CHK2 (68020+), which Unicorn does not implement (illegal instruction): the
        register is compared with the bounds pair at <ea>; Z = equal to either bound, C = out of
        range (QEMU's rule for a lower bound above the upper: the range wraps). The addressing
        modes the game uses: (An), d16(An). CHK2 out of range would trap: not emulated."""
        uc = self.uc
        op, ext = struct.unpack(">HH", uc.mem_read(pc, 4))
        if op & 0xF9C0 != 0x00C0 or ext & 0x07FF:
            return False
        size = {0: 1, 1: 2, 2: 4}[(op >> 9) & 3]
        mode, reg = (op >> 3) & 7, op & 7
        an = uc.reg_read(UC_M68K_REG_A0 + reg)
        if mode == 2:
            ea, length = an, 4
        elif mode == 5:
            d = struct.unpack(">h", uc.mem_read(pc + 4, 2))[0]
            ea, length = (an + d) & 0xFFFFFFFF, 6
        else:
            return False
        fmt = {1: ">bb", 2: ">hh", 4: ">ii"}[size]
        lb, ub = struct.unpack(fmt, uc.mem_read(ea, 2 * size))
        rn = (ext >> 12) & 7
        val = uc.reg_read((UC_M68K_REG_A0 if ext & 0x8000 else UC_M68K_REG_D0) + rn)
        if ext & 0x8000:                                     # An: compared as a long
            val = val - (1 << 32) if val & 0x80000000 else val
        else:                                                # Dn: its low byte / word / long, signed
            bits = 8 * size
            val &= (1 << bits) - 1
            val = val - (1 << bits) if val >> (bits - 1) else val
        u = lambda v: v & 0xFFFFFFFF                         # noqa: E731  unsigned comparisons
        lb, ub, v = u(lb), u(ub), u(val)
        out = (v > ub and v < lb) if ub < lb else (v > ub or v < lb)
        if out and ext & 0x0800:
            raise RuntimeError(f"CHK2 out of range at {pc:#x}")
        # Z and C are set between slices (run_call), with the CCR read and written by the CPU:
        # inside this hook neither works (SR reads 0x0 here, and writing SR = 0 switched A7 to the
        # user stack, 0: CONFIRMED on level 105, 2:0x4780, the first CMP2 the game runs).
        # X, N and V are kept (N, V undefined for CMP2; X not affected).
        if not self._slicing:
            raise RuntimeError(f"CMP2 at {pc:#x} outside a time slice: not emulated there")
        self.pending_cmp2 = (0x04 if v in (lb, ub) else 0) | (0x01 if out else 0)
        uc.reg_write(UC_M68K_REG_PC, pc + length)
        uc.emu_stop()
        return True

    # time: slices of emulated CPU, the vertical blank between them ---------------------
    # Blocks (straight runs of code Unicorn translates as one) per 1/60 s: 34,000, about 250,000
    # instructions (7.4 a block, measured over start-up), a 68040 at about 25 MHz. A slice ends at
    # the start of a block, never on an instruction count: Unicorn 2.1.3 stopped by count inside a
    # block loses the pending condition codes (CONFIRMED: 10:0x15aa cmpi.b then bne at a slice
    # boundary took the branch with Z set), so the run would not be the code's.
    SLICE_BLOCKS = 34_000
    VBL_RETURN = 0xFFE000               # trampoline the VBL tasks return to

    flush_pending = False
    # Time model. By default (idle_time False) a tick passes every SLICE_BLOCKS blocks: a 68040 of
    # fixed speed, so a heavy frame is interrupted by the vertical blank. idle_time True is the
    # generated port's model (tools/port68k/runtime.py idle): a tick passes where the code waits
    # for the vertical blank (2:0x71fc, the test in wait_vertical_blank 2:0x71ea) and in _Delay,
    # as on a Mac fast enough never to be interrupted; the slice budget (1000 x) is then only a
    # guard, and budget_ticks counts the ticks it caused (0 when the two models agree).
    idle_time = False
    IDLE_PC = 0x1271FC
    budget_ticks = 0
    _at_idle = False
    _skip_idle = False
    pending_cmp2 = None                 # Z | C of a CMP2 emulated in the hook, set after it stops
    _until_hit = False                  # run_call's until address reached
    _vbl_stop = False                   # a trap passed ticks (idle_time): its VBL tasks run next
    _blocks_left = 0
    _slicing = False

    def _count_block(self, uc, address, size, _user) -> None:
        if self._slicing:
            self._blocks_left -= 1
            if self._blocks_left < 0:
                uc.emu_stop()           # before this block runs: the flags are in the CPU state

    def _idle_hook(self, uc, address, size, _user) -> None:
        if not self._slicing:
            return
        if self._skip_idle:
            self._skip_idle = False
            return
        self._at_idle = True
        uc.emu_stop()

    def run_call(self, sid: int, entry: int, max_ticks: int, until: int | None = None,
                 stack: str = "new") -> None:
        """Call sid:entry as Mac68k.call does, but in slices of SLICE_BLOCKS blocks; after each, one
        tick passes (Ticks, _TickCount) and the installed VBL tasks run as the system runs them.
        stack "new": on a fresh stack (STOP pushed at its top); "push": called from the current
        stack (STOP pushed below it); "jump": going on at entry, nothing pushed (a continuation).
        until: an address at which it stops (before running it) instead of returning."""
        uc, m = self.uc, self.m
        if stack == "new":
            sp = STACK_TOP - 4
        elif stack == "push":
            sp = uc.reg_read(UC_M68K_REG_A7) - 4
        else:
            sp = uc.reg_read(UC_M68K_REG_A7)
        if stack != "jump":
            m.write_u32(sp, STOP)
        uc.reg_write(UC_M68K_REG_A7, sp)
        uc.reg_write(UC_M68K_REG_A5, A5)
        pc = m.segment(sid) + entry
        until_hook = None
        self._until_hit = False
        if until is not None:
            def at_until(uc_, address, size, _user):
                if self._slicing:
                    self._until_hit = True
                    uc_.emu_stop()
            until_hook = uc.hook_add(UC_HOOK_CODE, at_until, begin=until, end=until)
        try:
            self._run_slices(pc, sid, entry, max_ticks)
        finally:
            if until_hook is not None:
                uc.hook_del(until_hook)

    def _run_slices(self, pc: int, sid: int, entry: int, max_ticks: int) -> None:
        uc = self.uc
        if not getattr(self, "_block_hook", None):
            self._block_hook = uc.hook_add(UC_HOOK_BLOCK, self._count_block)
        if self.idle_time and not getattr(self, "_idle_hook_id", None):
            self._idle_hook_id = uc.hook_add(UC_HOOK_CODE, self._idle_hook, begin=self.IDLE_PC, end=self.IDLE_PC)
        for n in range(max_ticks):
            if self.progress and n % self.progress == 0 and n:
                print(f"  [{sid}:{entry:#x}] tick {n}: pc {self.where(pc)}, frames {self.frames}", flush=True)
            self._blocks_left = self.SLICE_BLOCKS * (1000 if self.idle_time else 1)
            self._slicing = True
            while True:
                try:
                    uc.emu_start(pc, STOP)
                finally:
                    self._slicing = False
                pc = uc.reg_read(UC_M68K_REG_PC)
                if self._until_hit:                                       # run_call's until: stop there
                    return
                if self._vbl_stop:                                        # a trap's ticks: their VBL
                    self._vbl_stop = False                                # tasks, then the slice goes on
                    while self.pending_vbl:
                        self.pending_vbl -= 1
                        self._tick(advance=False)
                    self._slicing = True
                    continue
                if self.pending_cmp2 is None:
                    break
                self._set_ccr(self._ccr() & ~0x05 | self.pending_cmp2)   # the CMP2 stopped the slice
                self.pending_cmp2 = None
                self._slicing = True                                      # the same slice goes on
            if pc == STOP:
                return
            if self.idle_time:
                if self._at_idle:                   # stopped at the wait's test, not yet run
                    self._at_idle = False
                    if pc != self.IDLE_PC:
                        raise RuntimeError(f"stopped for the vertical blank at {pc:#x}, not {self.IDLE_PC:#x}")
                    self._skip_idle = True           # the test runs once after this tick
                elif not self.flush_pending:
                    self.budget_ticks += 1
            if self.flush_pending:
                self.flush_pending = False
                buf = self.r32(A5 - 0x6ece)
                uc.ctl_remove_cache(buf, buf + 30000)
                continue                    # the rest of this tick's slice (approximately)
            self._tick()
            while self.pending_vbl:
                self.pending_vbl -= 1
                self._tick(advance=False)
        raise RuntimeError(f"no return after {max_ticks} ticks (pc {pc:#x})")

    def where(self, pc: int) -> str:
        if 0x100000 <= pc < 0x200000:
            seg, off = (pc - 0x100000) // 0x10000, (pc - 0x100000) % 0x10000
            fs = [e for e in self.func_starts.get(seg, []) if e[0] <= off]
            return f"{fs[-1][1] if fs else '?'}+{off - fs[-1][0]:#x}" if fs else f"{seg}:{off:#x}"
        return hex(pc)

    def _tick(self, advance: bool = True) -> None:
        """One vertical blank: Ticks + 1; each VBL task's vblCount (+10) counts down and, at 0, its
        vblAddr (+6) is called with A0 = the task, registers preserved around it."""
        uc = self.uc
        if advance:
            self.ticks += 1
            self.w32(0x16A, self.ticks)
        for task in list(self.vbl_tasks):
            count = self.r16(task + 10)
            if count <= 0:
                continue
            count -= 1
            self.w16(task + 10, count)
            if count == 0:
                regs = {r: uc.reg_read(r) for r in range(UC_M68K_REG_A0, UC_M68K_REG_A0 + 8)}
                regs.update({r: uc.reg_read(r) for r in range(UC_M68K_REG_D0, UC_M68K_REG_D0 + 8)})
                regs[UC_M68K_REG_PC] = uc.reg_read(UC_M68K_REG_PC)
                ccr = self._ccr()                                       # the condition codes too
                sp = regs[UC_M68K_REG_A7] - 0x40 - 4
                self.w32(sp, self.VBL_RETURN)
                uc.reg_write(UC_M68K_REG_A7, sp)
                uc.reg_write(UC_M68K_REG_A0, task)
                uc.emu_start(self.r32(task + 6), self.VBL_RETURN, count=2_000_000)
                self._set_ccr(ccr)
                for r, v in regs.items():
                    uc.reg_write(r, v)
                uc.reg_write(UC_M68K_REG_A7, regs[UC_M68K_REG_A7])
        self.sound.tick(self._interrupt_call)

    def _interrupt_call(self, addr: int, args: list[int]) -> None:
        """A routine called at interrupt time (a Sound Manager callback, Pascal: args pushed in
        order), registers and condition codes preserved around it, as for a VBL task."""
        uc = self.uc
        regs = {r: uc.reg_read(r) for r in range(UC_M68K_REG_A0, UC_M68K_REG_A0 + 8)}
        regs.update({r: uc.reg_read(r) for r in range(UC_M68K_REG_D0, UC_M68K_REG_D0 + 8)})
        regs[UC_M68K_REG_PC] = uc.reg_read(UC_M68K_REG_PC)
        ccr = self._ccr()
        sp = regs[UC_M68K_REG_A7] - 0x40
        for v in args:
            sp -= 4
            self.w32(sp, v)
        sp -= 4
        self.w32(sp, self.VBL_RETURN)
        uc.reg_write(UC_M68K_REG_A7, sp)
        uc.emu_start(addr, self.VBL_RETURN, count=20_000_000)
        self._set_ccr(ccr)
        for r, v in regs.items():
            uc.reg_write(r, v)

    # Unicorn 2.1.3 reads SR without the condition codes (always 0 there: CONFIRMED, moveq #-1
    # then SR reads 0x0 while move.w ccr gives 8), and writing SR switches stacks with its S bit.
    # So the CCR is read and set by the CPU itself, with MOVE from / to CCR run in place.
    CCR_READ, CCR_WRITE = 0xFFE100, 0xFFE104

    def _ccr(self) -> int:
        uc = self.uc
        d0 = uc.reg_read(UC_M68K_REG_D0)
        uc.mem_write(self.CCR_READ, bytes.fromhex("42C04E71"))          # move.w ccr, d0; nop
        uc.emu_start(self.CCR_READ, self.CCR_READ + 2)
        ccr = uc.reg_read(UC_M68K_REG_D0) & 0x1F
        uc.reg_write(UC_M68K_REG_D0, d0)
        return ccr

    def _set_ccr(self, ccr: int) -> None:
        uc = self.uc
        d0 = uc.reg_read(UC_M68K_REG_D0)
        uc.mem_write(self.CCR_WRITE, bytes.fromhex("44C04E71"))         # move.w d0, ccr; nop
        uc.reg_write(UC_M68K_REG_D0, ccr)
        uc.emu_start(self.CCR_WRITE, self.CCR_WRITE + 2)
        uc.reg_write(UC_M68K_REG_D0, d0)

    def run_level(self, frames: int) -> list[dict]:
        self.max_frames = frames
        self.prepare()
        try:
            self.run_main(5_000 + 20 * frames)
        except FrameLimit:
            pass
        return self.trace

    def prepare(self) -> None:
        """What the System has set up when the application starts, as far as start-up reads it
        (tools/port68k/boot.py builds the port's memory from here too)."""
        m = self.m
        m.write_u32(m.a5(-0x6ece), m.new_ptr(30000))           # q_unpack's code buffer
        # Low-memory globals the System sets: CurrentA5, CurStackBase, ROM85 (Color QuickDraw, 0x3FFF),
        # ROMBase (an empty area), Ticks (kept equal to the emulated tick count by _TickCount).
        self.w32(0x904, A5)
        self.w32(0x908, STACK_TOP)
        self.w16(0x28E, 0x3FFF)
        self.w32(0x2AE, 0xE80000)
        self.w32(0x16A, 0)
        # 2:0x67e0 at start-up: the main device's pixel buffer, row bytes, width, height (a 640 x 480,
        # 8-bit screen; the game tests width >= 0x280 itself).
        self.screen = m.new_ptr(640 * 480)
        self.w32(A5 - 0x10a, self.screen)
        self.w32(A5 - 0x112, 640)
        self.w32(A5 - 0x116, 640)
        self.w32(A5 - 0x10e, 480)
        self.w16(A5 - 0x544a, self.level)
        self.w16(A5 - 0x51aa, 8)


# Toolbox and OS traps ---------------------------------------------------------------------
def _pascal(sizes: list[int], result: int = 0, value=0):
    def h(g: Game, word: int) -> None:
        args = g.pop_pascal(sizes)
        if result:
            g.set_result(result, value(g, args) if callable(value) else value)
    return h


def _os(fn=None):
    def h(g: Game, word: int) -> None:
        if fn:
            fn(g, word)
        g.uc.reg_write(UC_M68K_REG_D0, 0)
    return h


def _new_ptr(g: Game, word: int) -> None:
    n = g.uc.reg_read(UC_M68K_REG_D0)
    g.uc.reg_write(UC_M68K_REG_A0, g.m.new_ptr(n))


def _new_handle(g: Game, word: int) -> None:
    n = g.uc.reg_read(UC_M68K_REG_D0)
    g.uc.reg_write(UC_M68K_REG_A0, g.m.new_handle(n))


def _block_move(g: Game, word: int) -> None:
    n = g.uc.reg_read(UC_M68K_REG_D0)
    src, dst = g.uc.reg_read(UC_M68K_REG_A0), g.uc.reg_read(UC_M68K_REG_A1)
    g.uc.mem_write(dst, bytes(g.uc.mem_read(src, n)))


def _get_keys(g: Game, word: int) -> None:
    (ptr,) = g.pop_pascal([4])
    km = bytearray(16)
    for k in g.keys_for_frame(g.frames):
        code = KEYCODES.get(k)
        if code is not None:
            km[code >> 3] |= 1 << (code & 7)
    g.uc.mem_write(ptr, bytes(km))


def _tick_count(g: Game, word: int) -> None:
    g.set_result(4, g.ticks)


def _os_dispatch(g: Game, word: int) -> None:
    """Process Manager (selector word on top): GetCurrentProcess 0x37 (PSN*), GetProcessInformation
    0x3a (PSN*, info*): both answer noErr, the info left as the caller set it."""
    (sel,) = g.pop_pascal([2])
    args = {0x37: [4], 0x3a: [4, 4]}.get(sel)
    if args is None:
        raise RuntimeError(f"_OSDispatch selector {sel:#x} not emulated")
    g.pop_pascal(args)
    g.set_result(2, 0)


def _delay(g: Game, word: int) -> None:
    """Delay(ticks): the time passes; the VBL tasks of those ticks run when the slice returns (a
    trap handler cannot start the CPU again): in the idle time model the slice stops right after
    the trap for them, as the port runs them there (tools/port68k/boot.py MacGlue)."""
    n = g.uc.reg_read(UC_M68K_REG_A0)
    g.uc.reg_write(UC_M68K_REG_D0, g.pass_ticks(n))


def _pack6(g: Game, word: int) -> None:
    """International Utilities. Selector 6, IUGetIntl(theID): NIL, as no itl0: 6:0x67a then takes
    the same case as region 0 (verUS) in its table at 6:0x71a (A5-0x3d72 = 0, A5-0x3d70 = 3):
    a US system (CONFIRMED in that table)."""
    sel = g.pop_pascal([2])[0]
    if sel != 6:
        raise RuntimeError(f"_Pack6 selector {sel} not emulated")
    g.pop_pascal([2])
    g.set_result(4, 0)


# Events and the Dialog Manager --------------------------------------------------------------
# The player's actions are given in advance: Game.menu_choices, (menu ID, item) chosen in the menu
# bar, one at each event loop turn, and Game.dialog_answers, what the player does in a modal
# dialog: {"text": {item: text}, "hit": item}. (Godot asks the player: FuryMac does the same.)
# A menu choice is delivered as the Mac does: a mouse-down event (EventRecord: what 1, message,
# when, where v / h, modifiers), FindWindow -> inMenuBar (1), MenuSelect -> menu << 16 | item.

def _next_event(g: Game, event: int) -> bool:
    if g.menu_choices and not g.menu_down:
        g.menu_down = True
        g.uc.mem_write(event, struct.pack(">HIIhhH", 1, 0, g.ticks & 0xFFFFFFFF, 5, 20, 0))
        return True
    g.uc.mem_write(event, bytes(16))                    # a null event
    return False


def _wait_next_event(g: Game, word: int) -> None:
    """FUNCTION WaitNextEvent(eventMask, VAR theEvent, sleep, mouseRgn): BOOLEAN. A menu choice
    given (Game.menu_choices) as its mouse-down; else false, after the sleep ticks have passed
    (what the Event Manager does with nothing to report: INFERRED; the game's event loop sleeps
    0x28 ticks, A5-0x5142, 3:0x1f8a)."""
    _mask, event, sleep, _rgn = g.pop_pascal([2, 4, 4, 4])
    got = _next_event(g, event)
    g.set_result(2, 0x0100 if got else 0)
    if not got:
        g.pass_ticks(sleep)


def _get_next_event(g: Game, word: int) -> None:          # FUNCTION GetNextEvent(mask, VAR event)
    _mask, event = g.pop_pascal([2, 4])
    g.set_result(2, 0x0100 if _next_event(g, event) else 0)


def _button(g: Game, word: int) -> None:
    """FUNCTION Button: BOOLEAN. True once for each click the player made (Game.clicks): a click
    is held for at least one call, as a Mac's button is down for some ticks (INFERRED). The title
    (6:0x168e) and a demo (6:0x12ec, with the demo flag A5-0x3b25: then 6:0x113e, CONFIRMED in
    that code) end on it; a menu choice is such a click too (the Play view)."""
    if g.clicks > 0:
        g.clicks -= 1
        g.set_result(2, 0x0100)
    else:
        g.set_result(2, 0)


def _find_window(g: Game, word: int) -> None:             # FUNCTION FindWindow(pt, VAR window)
    _pt, window = g.pop_pascal([4, 4])
    g.w32(window, 0)
    g.set_result(2, 1 if g.menu_down else 0)            # inMenuBar for the menu choice's mouse-down


def _menu_select(g: Game, word: int) -> None:             # FUNCTION MenuSelect(startPt): LONGINT
    g.pop_pascal([4])
    if g.menu_down and g.menu_choices:
        menu, item = g.menu_choices.pop(0)
        g.menu_down = False
        g.clicks = 0                                    # the button is up when MenuSelect returns
        g.set_result(4, (menu << 16) | item)
    else:
        g.set_result(4, 0)


def _ditl_items(data: bytes) -> list[tuple[int, tuple, bytes]]:
    """A DITL: (item count - 1), then per item a reserved long, its rect (top, left, bottom,
    right), its type byte (128: disabled), its data's length and data (padded to a word)."""
    n, p, out = struct.unpack_from(">h", data, 0)[0] + 1, 2, []
    for _ in range(n):
        rect = struct.unpack_from(">hhhh", data, p + 4)
        typ, ln = data[p + 12], data[p + 13]
        out.append((typ, rect, data[p + 14:p + 14 + ln]))
        p += 14 + ln + (ln & 1)
    return out


def _get_new_dialog(g: Game, word: int) -> None:
    """FUNCTION GetNewDialog(dialogID, dStorage, behind): DialogPtr. The DLOG and its DITL from the
    application: a dialog record (0xAA bytes) whose portRect (+0x10) is the DLOG's size and whose
    textH (+0xA0) is a TERec handle; per item, as the Dialog Manager makes them, a control record
    (0x128 bytes: owner +4, rect +8, title +0x28) for buttons and other controls, a handle on the
    text for static and editable text, none for pictures and user items."""
    dlog_id, storage, _behind = g.pop_pascal([2, 4, 4])
    dlog = (g.ex / "DLOG" / f"{dlog_id}.bin").read_bytes()
    top, left, bottom, right = struct.unpack_from(">hhhh", dlog, 0)
    ditl_id = struct.unpack_from(">h", dlog, 18)[0]
    dlg = storage or g.m.new_ptr(0xAA)
    g.uc.mem_write(dlg + 0x10, struct.pack(">hhhh", 0, 0, bottom - top, right - left))
    g.w32(dlg + 0xA0, g.m.new_handle(0x68))
    items = []
    for typ, rect, data in _ditl_items((g.ex / "DITL" / f"{ditl_id}.bin").read_bytes()):
        kind = typ & 0x7F
        if 4 <= kind <= 7:
            h = g.m.new_handle(0x128)
            ctl = g.r32(h)
            g.w32(ctl + 4, dlg)
            g.uc.mem_write(ctl + 8, struct.pack(">hhhh", *rect))
            g.uc.mem_write(ctl + 0x28, bytes([len(data)]) + data)
        elif kind in (8, 16):
            h = g.m.new_handle(len(data))
            g.uc.mem_write(g.r32(h), data)
        else:
            h = 0
        items.append((typ, rect, h))
    g.dialogs[dlg] = {"id": dlog_id, "bounds": (top, left, bottom, right), "items": items}
    g.set_result(4, dlg)


def _get_d_item(g: Game, word: int) -> None:   # GetDItem(dlg, itemNo, VAR type, VAR item, VAR box)
    dlg, n, typ, item, box = g.pop_pascal([4, 2, 4, 4, 4])
    t, rect, h = g.dialogs[dlg]["items"][n - 1]
    g.w16(typ, t)
    g.w32(item, h)
    g.uc.mem_write(box, struct.pack(">hhhh", *rect))


def _set_i_text(g: Game, word: int) -> None:              # SetIText(item, text: Str255)
    h, text = g.pop_pascal([4, 4])
    ln = g.uc.mem_read(text, 1)[0]
    data = bytes(g.uc.mem_read(text + 1, ln))
    g.m.set_handle_size(h, ln)
    g.uc.mem_write(g.r32(h), data)


def _get_i_text(g: Game, word: int) -> None:              # GetIText(item, VAR text: Str255)
    h, text = g.pop_pascal([4, 4])
    p = g.r32(h)
    ln = min(g.m.sizes.get(p, 0), 255)
    g.uc.mem_write(text, bytes([ln]) + bytes(g.uc.mem_read(p, ln)))


def _modal_dialog(g: Game, word: int) -> None:
    """ModalDialog(filterProc, VAR itemHit): the player's next answer (Game.dialog_answers): the
    texts typed into editable items, then the item hit. The filter procedure (the game's, 10:0x26aa
    for the new game dialog) is not called: it turns events into items, the answer is the item."""
    _filter, hit = g.pop_pascal([4, 4])
    if not g.dialog_answers:
        raise RuntimeError("ModalDialog: no answer given (Game.dialog_answers)")
    ans = g.dialog_answers.pop(0)
    dlg = list(g.dialogs)[-1]
    for n, text in ans.get("text", {}).items():
        h = g.dialogs[dlg]["items"][int(n) - 1][2]
        data = text.encode("mac_roman")[:255]
        g.m.set_handle_size(h, len(data))
        g.uc.mem_write(g.r32(h), data)
    g.w16(hit, int(ans["hit"]))


def _dispose_dialog(g: Game, word: int) -> None:          # DisposDialog(dlg)
    dlg = g.pop_pascal([4])[0]
    g.dialogs.pop(dlg, None)


def _random(g: Game, word: int) -> None:  # noqa: F811
    """QuickDraw's Random: randSeed = randSeed * 16807 mod (2^31 - 1), the low word returned
    (0x8000 as 0); randSeed starts at 1 after InitGraf. The QuickDraw globals are not set up, so
    the seed is kept here (INFERRED: the game never sets randSeed itself, to check)."""
    g.rand_seed = (g.rand_seed * 16807) % 0x7FFFFFFF
    v = g.rand_seed & 0xFFFF
    g.set_result(2, 0 if v == 0x8000 else v)


def _boolean(v):
    return lambda g, args: v


TRAPS = {
    "_NewPtr": _os(_new_ptr), "_NewPtrClear": _os(_new_ptr), "_NewHandle": _os(_new_handle),
    "_NewHandleClear": _os(_new_handle),
    "_DisposePtr": _os(lambda g, w: g.m.dispose_ptr(g.uc.reg_read(UC_M68K_REG_A0))),
    "_DisposPtr": _os(lambda g, w: g.m.dispose_ptr(g.uc.reg_read(UC_M68K_REG_A0))),
    "_DisposHandle": _os(lambda g, w: g.m.dispose_handle(g.uc.reg_read(UC_M68K_REG_A0))),
    "_DisposeHandle": _os(lambda g, w: g.m.dispose_handle(g.uc.reg_read(UC_M68K_REG_A0))), "_HLock": _os(), "_HUnlock": _os(), "_MoveHHi": _os(),
    "_CompactMem": _os(lambda g, w: None), "_BlockMove": _os(_block_move), "_FlushEvents": _os(),
    "_GetKeys": _get_keys, "_TickCount": _tick_count,
    "_HideCursor": _pascal([]), "_ShowCursor": _pascal([]), "_DrawMenuBar": _pascal([]),
    "_SetPort": _pascal([4]), "_GetPort": _pascal([4]), "_SizeWindow": _pascal([4, 2, 2, 2]),
    "_SetRect": _pascal([4, 2, 2, 2, 2]), "_GetPalette": _pascal([4], 4, 0),
    "_ActivatePalette": _pascal([4]), "_SetPalette": _pascal([4, 4, 2]), "_SetEntries": _pascal([2, 2, 4]),
    "_OSDispatch": _os_dispatch, "_Delay": _delay, "_Random": _pascal([], 2, None),
    "_CopyBits": _pascal([4, 4, 4, 4, 2, 4]), "_CopyMask": _pascal([4, 4, 4, 4, 4, 4]),
    "_PaintRect": _pascal([4]), "_EraseRect": _pascal([4]), "_FrameRect": _pascal([4]), "_InvertRect": _pascal([4]),
    "_RGBForeColor": _pascal([4]), "_RGBBackColor": _pascal([4]), "_ForeColor": _pascal([4]),
    "_BackColor": _pascal([4]), "_GetForeColor": _pascal([4]), "_GetBackColor": _pascal([4]),
    "_GetNextEvent": _get_next_event, "_WaitNextEvent": _wait_next_event,
    # main's initialisation (3:0x20ee): the managers are not emulated, their arguments popped
    "_InitGraf": _pascal([4]), "_InitFonts": _pascal([]), "_InitWindows": _pascal([]),
    "_InitMenus": _pascal([]), "_TEInit": _pascal([]), "_InitDialogs": _pascal([4]), "_TEIdle": _pascal([4]),
    "_Pack6": _pack6,
    "_GetNewDialog": _get_new_dialog, "_GetDItem": _get_d_item, "_SetIText": _set_i_text,
    "_GetIText": _get_i_text, "_ModalDialog": _modal_dialog, "_DisposDialog": _dispose_dialog,
    "_SelIText": _pascal([4, 2, 2, 2]), "_DrawDialog": _pascal([4]),
    "_Button": _button, "_SetCursor": _pascal([4]), "_InitCursor": _pascal([]),
    "_ObscureCursor": _pascal([]), "_GetMouse": _pascal([4]), "_SystemTask": _pascal([]),
    "_SndDoCommand": _pascal([4, 4, 2], 2, 0), "_SndDoImmediate": _pascal([4, 4], 2, 0),
    "_SndPlay": _pascal([4, 4, 2], 2, 0), "_SndNewChannel": _pascal([4, 2, 4, 4], 2, 0),
    "_SndDisposeChannel": _pascal([4, 2], 2, 0), "_SndControl": _pascal([2, 4], 2, 0),
    "_GetEntryColor": _pascal([4, 2, 4]), "_SetEntryColor": _pascal([4, 2, 4]),
    "_MoveTo": _pascal([2, 2]), "_LineTo": _pascal([2, 2]), "_PenSize": _pascal([2, 2]),
    "_TextFont": _pascal([2]), "_TextSize": _pascal([2]), "_TextFace": _pascal([2]), "_TextMode": _pascal([2]),
    "_DrawString": _pascal([4]), "_DrawChar": _pascal([2]), "_StringWidth": _pascal([4], 2, 0),
}
TRAPS["_Random"] = _random


US_PER_TICK = 16_667                    # emulated time: one tick per slice, nothing in between


def _ins_time(g: Game, word: int) -> None:
    g.time_tasks[g.uc.reg_read(UC_M68K_REG_A0)] = None


def _prime_time(g: Game, word: int) -> None:
    """PrimeTime(A0 task, D0 count): count > 0 milliseconds, < 0 -microseconds."""
    d0 = g.uc.reg_read(UC_M68K_REG_D0)
    d0 = d0 - (1 << 32) if d0 & 0x80000000 else d0
    g.time_tasks[g.uc.reg_read(UC_M68K_REG_A0)] = (g.ticks * US_PER_TICK, d0)


def _rmv_time(g: Game, word: int) -> None:
    """RmvTime: tmCount (+10) = the time left, in the unit it was primed in (-microseconds or
    milliseconds), 0 if it ran out. The tasks of this game are removed well before (60 s), so
    their tmAddr is never called here; one that runs out raises."""
    task = g.uc.reg_read(UC_M68K_REG_A0)
    primed = g.time_tasks.pop(task, None)
    left = 0
    if primed:
        start, count = primed
        total = -count if count < 0 else count * 1000
        left_us = total - (g.ticks * US_PER_TICK - start)
        if left_us <= 0:
            raise RuntimeError(f"Time Manager task {task:#x} ran out (tmAddr not emulated)")
        left = -left_us if count < 0 else left_us // 1000
    g.w32(task + 10, left & 0xFFFFFFFF)


TRAPS["_InsTime"] = _os(_ins_time)
TRAPS["_InsXTime"] = _os(_ins_time)
TRAPS["_PrimeTime"] = _os(_prime_time)
TRAPS["_RmvTime"] = _os(_rmv_time)


def _flush_code_cache(g: Game, word: int) -> None:
    """$A0BD after q_unpack has written its decoder (A5-0x6ece): the processor's caches are
    flushed. Here: the emulator's translated code for that buffer is dropped, between slices."""
    g.flush_pending = True
    g.uc.emu_stop()


TRAPS["_Trap_A0BD"] = _os(_flush_code_cache)


def _param_block_ok(g: Game, word: int) -> None:
    """Device-driver calls with a parameter block in A0 (_Control, _Status, _KillIO): answered
    noErr (ioResult at +0x10 = 0); no driver is emulated (sound, the keyboard come from TRAPS)."""
    g.w16(g.uc.reg_read(UC_M68K_REG_A0) + 0x10, 0)


def _get_ptr_size(g: Game, word: int) -> None:
    g.uc.reg_write(UC_M68K_REG_D0, g.m.sizes.get(g.uc.reg_read(UC_M68K_REG_A0), 0))


def _get_handle_size_keep(g: Game) -> None:
    h = g.uc.reg_read(UC_M68K_REG_A0)
    g.uc.reg_write(UC_M68K_REG_D0, g.m.sizes.get(g.r32(h), 0))


def _set_handle_size(g: Game, word: int) -> None:
    g.m.set_handle_size(g.uc.reg_read(UC_M68K_REG_A0), g.uc.reg_read(UC_M68K_REG_D0))
    g.uc.reg_write(UC_M68K_REG_D0, 0)


def _free_mem(g: Game, word: int) -> None:
    g.uc.reg_write(UC_M68K_REG_D0, 0x400000)


TRAPS.update({"_GetHandleSize": lambda g, w: _get_handle_size_keep(g), "_GetPtrSize": _get_ptr_size,
              "_SetHandleSize": _set_handle_size, "_FreeMem": _free_mem, "_MaxMem": _free_mem,
              "_PurgeMem": _os(), "_HPurge": _os(), "_HNoPurge": _os(), "_HGetState": _os(),
              "_HSetState": _os(), "_EmptyHandle": _os(), "_HSetRBit": _os(), "_HClrRBit": _os(),
              "_MoveHHi": _os(), "_ReserveMem": _os(), "_MaxApplZone": _os(), "_MoreMasters": _os()})


class SoundManager:
    """The Sound Manager as the game uses it (CONFIRMED in its code): two channels (SndNewChannel,
    sampledSynth), each playing a double buffer (SndPlayDoubleBuffer): the music, 4:0x234 (0x345
    frames a buffer, 0x3551FBBA Hz, its callback 4:0x152 mixing the MOD, 4:0x3ce), and the
    effects, 9:0x7fc (0x200 frames, A5-0x6b60 Hz: 0x2B7745D1 or 0x15BBA2E8, callback 9:0x8bc
    copying the PSND playing). The header (Inside Macintosh: Sound 2-99): numChannels, sampleSize,
    compressionID, packetSize (words), sampleRate (Fixed), bufferPtr[2], doubleBack; a buffer:
    dbNumFrames, dbFlags (1 ready, 4 last), dbUserInfo[2], then the samples (offset 16).
    Time: a channel plays rate / 60 frames each tick (the VBL clock; its own clock on a Mac:
    INFERRED close enough). A buffer played to its end: if flagged last, the channel stops; else
    its ready flag is cleared and doubleBack(chan, buffer) called at interrupt time to refill it,
    while the other buffer plays. The samples played are kept per channel (`out`, unsigned 8-bit,
    with the rate), for the Play view and the checks."""

    CHANNEL_SIZE = 0x424            # SndChannel with stdQLength 128 commands (INFERRED, IM: Sound)

    def __init__(self, g):
        self.g = g
        self.playing: dict[int, dict] = {}
        self.out: dict[int, bytearray] = {}
        self.rates: dict[int, int] = {}
        self.keep_output = True

    def new_channel(self, var: int) -> None:
        g = self.g
        if g.r32(var) == 0:
            g.w32(var, g.m.new_ptr(self.CHANNEL_SIZE))

    def play_double_buffer(self, chan: int, hdr: int) -> None:
        g = self.g
        self.playing[chan] = {"rate": g.r32(hdr + 8), "bufs": [g.r32(hdr + 12), g.r32(hdr + 16)],
                              "back": g.r32(hdr + 20), "cur": 0, "pos": 0, "frac": 0}
        self.out.setdefault(chan, bytearray())
        self.rates[chan] = self.playing[chan]["rate"]

    def stop(self, chan: int) -> None:
        self.playing.pop(chan, None)

    def status(self, chan: int, length: int, rec: int) -> None:
        """SCStatus: start, end, current time (longs), then scChannelBusy (+12), ...: zeroed, busy
        while a double buffer plays."""
        g = self.g
        g.uc.mem_write(rec, bytes(length))
        if length > 12 and chan in self.playing:
            g.w8(rec + 12, 1)

    def tick(self, call) -> None:
        g = self.g
        for chan in list(self.playing):
            ch = self.playing.get(chan)
            if ch is None:
                continue
            ch["frac"] += ch["rate"]
            n, ch["frac"] = divmod(ch["frac"], 60 << 16)
            while n > 0 and chan in self.playing:
                buf = ch["bufs"][ch["cur"]]
                frames = g.r32(buf)
                take = min(n, max(0, frames - ch["pos"]))
                if take and self.keep_output:
                    self.out[chan] += g.uc.mem_read(buf + 16 + ch["pos"], take)
                ch["pos"] += take
                n -= take
                if ch["pos"] < frames:
                    break
                flags = g.r32(buf + 4)
                if flags & 4:                                   # dbLastBuffer: the channel stops
                    self.stop(chan)
                    break
                g.w32(buf + 4, flags & ~1)
                ch["cur"], ch["pos"] = ch["cur"] ^ 1, 0
                call(ch["back"], [chan, buf])                   # refill it (Pascal: chan, buffer)
                if not g.r32(ch["bufs"][ch["cur"]] + 4) & 1:   # the next one not ready: stops
                    self.stop(chan)                             # (INFERRED)


def _snd_new_channel(g: Game, word: int) -> None:
    """FUNCTION SndNewChannel(VAR chan, synth, init, userRoutine): OSErr. A channel record
    allocated when chan is NIL (IM: Sound 2-127)."""
    var, _synth, _init, _routine = g.pop_pascal([4, 2, 4, 4])
    g.sound.new_channel(var)
    g.set_result(2, 0)


def _snd_dispose_channel(g: Game, word: int) -> None:     # SndDisposeChannel(chan, quietNow)
    chan, _quiet = g.pop_pascal([4, 2])
    g.sound.stop(chan)
    g.set_result(2, 0)


def _bit_or(g: Game, word: int) -> None:                  # FUNCTION BitOr(long1, long2): LONGINT
    a, b = g.pop_pascal([4, 4])
    g.set_result(4, a | b)


def _sound_dispatch(g: Game, word: int) -> None:
    """Sound Manager 3 calls (selector in D0): SndPlayDoubleBuffer 0x00200008 (chan, params),
    SndChannelStatus 0x00100008 (chan, length, status*), SndSoundManagerVersion 0x000C0008
    (answered 0)."""
    sel = g.uc.reg_read(UC_M68K_REG_D0)
    if sel == 0x00200008:
        chan, hdr = g.pop_pascal([4, 4])
        g.sound.play_double_buffer(chan, hdr)
    elif sel == 0x00100008:
        chan, length, rec = g.pop_pascal([4, 2, 4])
        g.sound.status(chan, length, rec)
    elif sel == 0x000C0008:
        g.pop_pascal([])
    else:
        raise RuntimeError(f"_SoundDispatch selector {sel:#010x} not emulated")
    g.set_result(4 if sel == 0x000C0008 else 2, 0)


TRAPS["_SoundDispatch"] = _sound_dispatch
TRAPS.update({"_SndNewChannel": _snd_new_channel, "_SndDisposeChannel": _snd_dispose_channel,
              "_BitOr": _bit_or})


def _get_trap_address(g: Game, word: int) -> None:
    """A distinct address per trap number (OS / Toolbox told apart): every trap, _Unimplemented
    included, looks implemented, as on System 7."""
    n = g.uc.reg_read(UC_M68K_REG_D0) & 0x3FF
    tool = (word & 0x0600) == 0x0600 or (n >= 0x100 and (word & 0x0200) == 0)
    g.uc.reg_write(UC_M68K_REG_A0, 0xE00000 + (0x1000 if tool else 0) + n * 4)


GESTALT = {b"sysv": 0x0750, b"proc": 5, b"fpu ": 2, b"qd  ": 0x0230, b"cput": 4, b"mmu ": 4,
           b"addr": 0x7, b"ram ": 0x01000000, b"lram": 0x01000000, b"vm  ": 0}


def _gestalt(g: Game, word: int) -> None:
    """Gestalt (selector in D0, response in A0, error in D0): a 68040 Mac with an FPU, 32-bit Color
    QuickDraw 2.3, System 7.5, 16 MB; any other selector answers gestaltUndefSelectorErr and is
    listed (g.gestalt_asked) so its consequence can be checked."""
    sel = g.uc.reg_read(UC_M68K_REG_D0).to_bytes(4, "big")
    g.gestalt_asked.add(sel.decode("mac_roman"))
    if sel in GESTALT:
        g.uc.reg_write(UC_M68K_REG_A0, GESTALT[sel])
        g.uc.reg_write(UC_M68K_REG_D0, 0)
    else:
        g.uc.reg_write(UC_M68K_REG_A0, 0)
        g.uc.reg_write(UC_M68K_REG_D0, (-5551) & 0xFFFFFFFF)


TRAPS["_Gestalt"] = _gestalt


def _dummy_handle(g: Game, args) -> int:
    """A harmless non-nil handle (a 256-byte zeroed block) for calls whose result is only kept or
    passed back: menus, windows, devices, palettes."""
    if not getattr(g, "_dummy", 0):
        g._dummy = g.m.new_handle(256)
    return g._dummy


def _screen_device(g: Game, args) -> int:
    """The main screen as a GDevice handle: gdPMap (+0x16) a PixMap handle (baseAddr the 640 x 480
    buffer, rowBytes 640 | 0x8000, bounds, pixelSize 8 at +0x20), gdRect (+0x22) 0, 0, 480, 640,
    as 2:0x67e0 reads it."""
    if not getattr(g, "_gdevice", 0):
        m = g.m
        pm_h = m.new_handle(50)
        pm = g.r32(pm_h)
        g.w32(pm, g.screen)
        g.w16(pm + 4, 640 | 0x8000)
        for k, v in enumerate((0, 0, 480, 640)):
            g.w16(pm + 6 + 2 * k, v)
        g.w16(pm + 0x20, 8)
        gd_h = m.new_handle(0x3e)
        gd = g.r32(gd_h)
        g.w32(gd + 0x16, pm_h)
        for k, v in enumerate((0, 0, 480, 640)):
            g.w16(gd + 0x22 + 2 * k, v)
        g._gdevice = gd_h
    return g._gdevice


TRAPS.update({
    # Menu Manager
    "_DisableItem": _pascal([4, 2]), "_EnableItem": _pascal([4, 2]), "_CheckItem": _pascal([4, 2, 2]),
    "_SetItemMark": _pascal([4, 2, 2]), "_GetMHandle": _pascal([2], 4, _dummy_handle),
    "_HiliteMenu": _pascal([2]), "_SetItem": _pascal([4, 2, 4]), "_GetItem": _pascal([4, 2, 4]),
    "_CountMItems": _pascal([4], 2, 0), "_InsertMenu": _pascal([4, 2]), "_DeleteMenu": _pascal([2]),
    "_SetItemCmd": _pascal([4, 2, 2]), "_GetItemCmd": _pascal([4, 2, 4]), "_SetItemIcon": _pascal([4, 2, 2]),
    "_SetItemStyle": _pascal([4, 2, 2]), "_GetItemMark": _pascal([4, 2, 4]), "_AppendMenu": _pascal([4, 4]),
    "_InsMenuItem": _pascal([4, 4, 2]), "_DelMenuItem": _pascal([4, 2]), "_GetMenuBar": _pascal([], 4, 0),
    "_SetMenuBar": _pascal([4]), "_GetNewMBar": _pascal([2], 4, _dummy_handle), "_AddResMenu": _pascal([4, 4]),
    "_InvalMenuBar": _pascal([]), "_ClearMenuBar": _pascal([]), "_GetMenu": _pascal([2], 4, _dummy_handle),
    "_NewMenu": _pascal([2, 4], 4, _dummy_handle), "_DisposeMenu": _pascal([4]), "_DisposMenu": _pascal([4]),
    "_MenuSelect": _pascal([4], 4, 0), "_MenuKey": _pascal([2], 4, 0), "_FlashMenuBar": _pascal([2]),
    # Window Manager and points / rectangles
    "_ShowWindow": _pascal([4]), "_HideWindow": _pascal([4]), "_SelectWindow": _pascal([4]),
    "_BringToFront": _pascal([4]), "_DisposWindow": _pascal([4]), "_DrawGrowIcon": _pascal([4]),
    "_MoveWindow": _pascal([4, 2, 2, 2]), "_FrontWindow": _pascal([], 4, 0), "_FindWindow": _pascal([4, 4], 2, 0),
    "_BeginUpdate": _pascal([4]), "_EndUpdate": _pascal([4]), "_InvalRect": _pascal([4]), "_ValidRect": _pascal([4]),
    "_GlobalToLocal": _pascal([4]), "_LocalToGlobal": _pascal([4]), "_SetOrigin": _pascal([2, 2]),
    "_ClipRect": _pascal([4]), "_OffsetRect": None, "_InsetRect": None,
    "_SectRect": _pascal([4, 4, 4], 2, 0), "_PtInRect": _pascal([4, 4], 2, 0),
    # devices, palettes, colours
    "_GetGDevice": _pascal([], 4, _screen_device), "_SetGDevice": _pascal([4]),
    "_GetMainDevice": _pascal([], 4, _screen_device), "_GetMaxDevice": _pascal([4], 4, _screen_device),
    "_GetDeviceList": _pascal([], 4, _screen_device), "_GetNextDevice": _pascal([4], 4, 0),
    "_NSetPalette": _pascal([4, 4, 2]), "_GetNewPalette": _pascal([2], 4, _dummy_handle),
    "_DisposePalette": _pascal([4]), "_PmForeColor": _pascal([2]), "_PmBackColor": _pascal([2]),
    "_Index2Color": _pascal([4, 4]), "_Color2Index": _pascal([4], 4, 0),
})


def _offset_rect(g: Game, word: int) -> None:            # PROCEDURE OffsetRect(VAR r; dh, dv)
    r, dh, dv = g.pop_pascal([4, 2, 2])
    for k, d in ((0, dv), (2, dh), (4, dv), (6, dh)):
        g.w16(r + k, g.r16(r + k) + (d - 0x10000 if d & 0x8000 else d))


def _inset_rect(g: Game, word: int) -> None:             # PROCEDURE InsetRect(VAR r; dh, dv)
    r, dh, dv = g.pop_pascal([4, 2, 2])
    dh = dh - 0x10000 if dh & 0x8000 else dh
    dv = dv - 0x10000 if dv & 0x8000 else dv
    for k, d in ((0, dv), (2, dh), (4, -dv), (6, -dh)):
        g.w16(r + k, g.r16(r + k) + d)


def _set_rect(g: Game, word: int) -> None:               # PROCEDURE SetRect(VAR r; left, top, right, bottom)
    r, left, top, right, bottom = g.pop_pascal([4, 2, 2, 2, 2])
    for k, v in enumerate((top, left, bottom, right)):
        g.w16(r + 2 * k, v)


def _palette_dispatch(g: Game, word: int) -> None:
    """Palette Manager dispatch: D0 = (argument bytes << 8) | selector. HasDepth (0x14): yes;
    SetDepth (0x13): noErr. The game asks for an 8-bit device (2:0x679a, 2:0x6bec...)."""
    sel = g.uc.reg_read(UC_M68K_REG_D0) & 0xFFFF
    nbytes, code = sel >> 8, sel & 0xFF
    if code not in (0x13, 0x14):
        raise RuntimeError(f"_PaletteDispatch selector {sel:#06x} not emulated")
    sp = g.uc.reg_read(UC_M68K_REG_A7)
    g.uc.reg_write(UC_M68K_REG_A7, sp + nbytes)
    g.set_result(2, 1 if code == 0x14 else 0)


TRAPS["_PaletteDispatch"] = _palette_dispatch

# HighLevelFSDispatch (selector in D0): argument bytes of the FSSpec calls (Inside Macintosh:
# Files, 2-...), all functions returning an OSErr, FSpCreateResFile (14) a procedure.
FSSPEC_ARGS = {1: 14, 2: 10, 3: 10, 4: 14, 5: 10, 6: 4, 7: 8, 8: 8, 9: 4, 10: 4, 11: 8, 12: 8,
               13: 6, 14: 14, 15: 8}


def _high_level_fs_dispatch(g: Game, word: int) -> None:
    """The FSSpec calls: arguments popped, fnfErr (-43) answered (FSpOpenResFile: -1, no file;
    FSpCreateResFile: nothing): no file system is emulated. 9:0x228 opens a file this way
    (FSpOpenRF, selector 3) and takes the error path."""
    sel = g.uc.reg_read(UC_M68K_REG_D0) & 0xFFFF
    if sel not in FSSPEC_ARGS:
        raise RuntimeError(f"_HighLevelFSDispatch selector {sel} not emulated")
    sp = g.uc.reg_read(UC_M68K_REG_A7)
    g.uc.reg_write(UC_M68K_REG_A7, sp + FSSPEC_ARGS[sel])
    if sel != 14:
        g.set_result(2, 0xFFFF if sel == 13 else (-43) & 0xFFFF)


TRAPS["_HighLevelFSDispatch"] = _high_level_fs_dispatch


def _open_cport(g: Game, word: int) -> None:
    """PROCEDURE OpenCPort(port: CGrafPtr), as Color QuickDraw initialises it on the main device:
    portPixMap (+2) a new PixMap handle on the screen (640 x 480, 8 bits), portRect (+0x10) the
    screen, visRgn (+0x18) and clipRgn (+0x1c) rectangular regions of the screen."""
    (port,) = g.pop_pascal([4])
    m = g.m
    pm_h = m.new_handle(50)
    pm = g.r32(pm_h)
    g.w32(pm, g.screen)
    g.w16(pm + 4, 640 | 0x8000)
    for k, v in enumerate((0, 0, 480, 640)):
        g.w16(pm + 6 + 2 * k, v)
    g.w16(pm + 0x20, 8)
    g.w32(port + 2, pm_h)
    g.w16(port + 6, 0xC000)                                  # portVersion: a colour port
    for k, v in enumerate((0, 0, 480, 640)):
        g.w16(port + 0x10 + 2 * k, v)
    for off in (0x18, 0x1C):
        rh = m.new_handle(10)
        r = g.r32(rh)
        g.w16(r, 10)
        for k, v in enumerate((0, 0, 480, 640)):
            g.w16(r + 2 + 2 * k, v)
        g.w32(port + off, rh)


TRAPS["_OpenCPort"] = _open_cport


def _new_cwindow(g: Game, word: int) -> None:
    """FUNCTION NewCWindow(wStorage, boundsRect, title, visible, procID, behind, goAwayFlag, refCon):
    a 0xAA-byte window record (wStorage if given), its port opened on the screen as OpenCPort does,
    portRect the bounds' size, refCon kept at +0xA0 (CWindowRecord)."""
    storage, bounds, title, vis, proc, behind, goaway, refcon = g.pop_pascal([4, 4, 4, 2, 2, 4, 2, 4])
    w = storage or g.m.new_ptr(0xAA)
    sp = g.uc.reg_read(UC_M68K_REG_A7)
    g.uc.reg_write(UC_M68K_REG_A7, sp - 4)
    g.w32(sp - 4, w)
    _open_cport(g, word)                                     # pops the pushed port again
    top, left, bottom, right = (g.r16(bounds + 2 * k) for k in range(4))
    for k, v in enumerate((0, 0, bottom - top, right - left)):
        g.w16(w + 0x10 + 2 * k, v)
    g.w32(w + 0xA0, refcon)
    g.set_result(4, w)


TRAPS["_NewCWindow"] = _new_cwindow
TRAPS["_NewWindow"] = _new_cwindow


def _get_new_cwindow(g: Game, word: int) -> None:
    """FUNCTION GetNewCWindow(windowID, wStorage, behind): the window of WIND windowID (application
    fork: bounds in its first 8 bytes, refCon at +0x12), made as NewCWindow makes one."""
    wid, storage, behind = g.pop_pascal([2, 4, 4])
    h = _app_resource(g, "WIND", wid - 0x10000 if wid & 0x8000 else wid)
    if not h:
        raise RuntimeError(f"WIND {wid} missing")
    wind = g.r32(h)
    w = storage or g.m.new_ptr(0xAA)
    sp = g.uc.reg_read(UC_M68K_REG_A7)
    g.uc.reg_write(UC_M68K_REG_A7, sp - 4)
    g.w32(sp - 4, w)
    _open_cport(g, word)
    top, left, bottom, right = (g.r16(wind + 2 * k) for k in range(4))
    for k, v in enumerate((0, 0, bottom - top, right - left)):
        g.w16(w + 0x10 + 2 * k, v)
    g.w32(w + 0xA0, g.r32(wind + 0x12))
    g.set_result(4, w)


TRAPS["_GetNewCWindow"] = _get_new_cwindow
TRAPS["_GetNewWindow"] = _get_new_cwindow


def _set_wrefcon(g: Game, word: int) -> None:
    w, v = g.pop_pascal([4, 4])
    g.w32(w + 0xA0, v)


TRAPS.update({
    "_GetWRefCon": _pascal([4], 4, lambda g, a: g.r32(a[0] + 0xA0)), "_SetWRefCon": _set_wrefcon,
    "_SetWTitle": _pascal([4, 4]), "_GetWTitle": _pascal([4, 4]), "_ShowHide": _pascal([4, 2]),
    "_HiliteWindow": _pascal([4, 2]), "_DragWindow": _pascal([4, 4, 4]), "_GrowWindow": _pascal([4, 4, 4], 4, 0),
    "_TrackGoAway": _pascal([4, 4], 2, 0), "_ZoomWindow": _pascal([4, 2, 2]), "_InvalRgn": _pascal([4]),
    "_ValidRgn": _pascal([4]), "_CloseWindow": _pascal([4]), "_DisposeWindow": _pascal([4]),
    "_SetWindowPic": _pascal([4, 4]), "_GetWindowPic": _pascal([4], 4, 0), "_SendBehind": _pascal([4, 4]),
    "_SetPortPix": _pascal([4]), "_GetCWMgrPort": _pascal([4]), "_GetWMgrPort": _pascal([4]),
    "_DrawControls": _pascal([4]), "_HiliteControl": _pascal([4, 2]), "_SetCtlValue": _pascal([4, 2]),
    "_GetCtlValue": _pascal([4], 2, 0), "_ShowControl": _pascal([4]), "_HideControl": _pascal([4]),
})


def _vinstall(g: Game, word: int) -> None:
    task = g.uc.reg_read(UC_M68K_REG_A0)
    if task not in g.vbl_tasks:
        g.vbl_tasks.append(task)


def _vremove(g: Game, word: int) -> None:
    task = g.uc.reg_read(UC_M68K_REG_A0)
    if task in g.vbl_tasks:
        g.vbl_tasks.remove(task)


TRAPS.update({"_VInstall": _os(_vinstall), "_VRemove": _os(_vremove)})
# SlotVInstall / SlotVRemove (task in A0, slot in D0): as VInstall, the slot's interrupt being the
# emulated vertical blank (one screen)
TRAPS.update({"_SlotVInstall": _os(_vinstall), "_SlotVRemove": _os(_vremove)})


def _sys_environs(g: Game, word: int) -> None:
    """SysEnvirons(versionRequested D0, theWorld A0) -> D0: the machine Gestalt describes (68040
    with an FPU, Color QuickDraw, System 7.5); machineType 0, envMachUnknown (the game only tests
    it is not negative, 3:0x185e), an extended keyboard, the boot volume -1."""
    rec = g.uc.reg_read(UC_M68K_REG_A0)
    version = min(g.uc.reg_read(UC_M68K_REG_D0) & 0xFFFF, 2) or 1
    g.uc.mem_write(rec, struct.pack(">hhhhBBhhh", version, 0, 0x0750, 5, 1, 1, 2, 0, -1))
    g.uc.reg_write(UC_M68K_REG_D0, 0)


TRAPS["_SysEnvirons"] = _sys_environs
TRAPS.update({"_FindWindow": _find_window, "_MenuSelect": _menu_select})    # a menu choice (events)
TRAPS.update({"_HiWord": _pascal([4], 2, lambda g, a: a[0] >> 16),            # the event loop's menu code
              "_LoWord": _pascal([4], 2, lambda g, a: a[0] & 0xFFFF)})


def _app_resource(g: Game, typ: str, rid: int) -> int:
    """A handle on a resource of the application's own fork (sources/extracted/<ed>/<TYPE>/<id>.bin),
    one handle per resource as the Resource Manager keeps it; 0 if absent (ResError resNotFound)."""
    key = (typ, rid)
    if key not in g.app_handles:
        path = g.ex / typ.replace(" ", "_") / f"{rid}.bin"
        if not path.exists():
            g.res_error = -192
            return 0
        data = path.read_bytes()
        h = g.m.new_handle(len(data))
        g.uc.mem_write(g.r32(h), data)
        g.app_handles[key] = h
    g.res_error = 0
    return g.app_handles[key]


def _get_resource(g: Game, word: int) -> None:          # FUNCTION GetResource(theType; theID): Handle
    t, rid = g.pop_pascal([4, 2])
    g.set_result(4, _app_resource(g, t.to_bytes(4, "big").decode("mac_roman"), rid - 0x10000 if rid & 0x8000 else rid))


def _typed_resource(typ: str):
    def h(g: Game, word: int) -> None:                     # GetPicture / GetCTable / GetCursor (id)
        (rid,) = g.pop_pascal([2])
        g.set_result(4, _app_resource(g, typ, rid - 0x10000 if rid & 0x8000 else rid))
    return h


def _get_ind_string(g: Game, word: int) -> None:       # PROCEDURE GetIndString(VAR s; strListID, index)
    dst, lid, index = g.pop_pascal([4, 2, 2])
    h = _app_resource(g, "STR#", lid)
    g.uc.mem_write(dst, b"\0")
    if h:
        p = g.r32(h)
        n = g.r16(p)
        at = p + 2
        for k in range(1, n + 1):
            ln = g.uc.mem_read(at, 1)[0]
            if k == index:
                g.uc.mem_write(dst, bytes(g.uc.mem_read(at, ln + 1)))
                break
            at += ln + 1


def _new_rgn(g: Game, args) -> int:
    h = g.m.new_handle(10)
    g.w16(g.r32(h), 10)
    return h


TRAPS.update({
    "_ClosePort": _pascal([4]), "_OpenPort": _pascal([4]), "_InitPort": _pascal([4]),
    "_PortSize": _pascal([2, 2]), "_MovePortTo": _pascal([2, 2]), "_SetPortBits": _pascal([4]),
    "_PenPat": _pascal([4]), "_PenNormal": _pascal([]), "_BackPat": _pascal([4]), "_PenMode": _pascal([2]),
    "_FillRect": _pascal([4, 4]), "_FillCRect": _pascal([4, 4]), "_PaintOval": _pascal([4]),
    "_RectRgn": _pascal([4, 4]), "_NewRgn": _pascal([], 4, _new_rgn), "_DisposeRgn": _pascal([4]),
    "_DisposRgn": _pascal([4]), "_CopyRgn": _pascal([4, 4]), "_SetRectRgn": _pascal([4, 2, 2, 2, 2]),
    "_SetClip": _pascal([4]), "_GetClip": _pascal([4]), "_DisposPixMap": _pascal([4]),
    "_DisposCTable": _pascal([4]), "_SetCCursor": _pascal([4]), "_ShieldCursor": _pascal([4, 4]),
    "_DrawPicture": _pascal([4, 4]), "_KillPicture": _pascal([4]), "_ReleaseResource": _pascal([4]),
    "_DetachResource": _pascal([4]), "_LoadResource": _pascal([4]), "_HomeResFile": _pascal([4], 2, 0),
    "_CurResFile": _pascal([], 2, 0), "_UseResFile": _pascal([2]), "_SetResLoad": _pascal([2]),
    "_ResError": _pascal([], 2, lambda g, a: g.res_error & 0xFFFF),
    "_GetResource": _get_resource, "_Get1Resource": _get_resource,
    "_GetPicture": _typed_resource("PICT"), "_GetCTable": _typed_resource("clut"),
    "_GetCursor": _typed_resource("CURS"), "_GetCCursor": _typed_resource("crsr"),
    "_GetIndString": _get_ind_string, "_PaintRgn": _pascal([4]), "_EraseRgn": _pascal([4]),
    "_CloseResFile": _pascal([2]), "_UpdateResFile": _pascal([2]), "_AddResource": _pascal([4, 4, 2, 4]),
    "_ChangedResource": _pascal([4]), "_WriteResource": _pascal([4]), "_RmveResource": _pascal([4]),
    "_GetResInfo": _pascal([4, 4, 4, 4]), "_SizeRsrc": _pascal([4], 4, 0), "_Count1Resources": _pascal([4], 2, 0),
    "_CountResources": _pascal([4], 2, 0), "_GetNamedResource": _pascal([4, 4], 4, 0),
    "_Get1NamedResource": _pascal([4, 4], 4, 0), "_OpenResFile": _pascal([4], 2, 0xFFFF),
    "_UniqueID": _pascal([4], 2, 1000), "_SetResAttrs": _pascal([4, 2]), "_GetResAttrs": _pascal([4], 2, 0),
})
TRAPS["_InitCPort"] = _open_cport
TRAPS["_CloseCPort"] = _pascal([4])


def _set_palette(g: Game, word: int) -> None:          # PROCEDURE SetPalette(w, srcPalette, cUpdates)
    w, pal, _ = g.pop_pascal([4, 4, 2])
    g.window_palette = pal


def _get_palette(g: Game, word: int) -> None:          # FUNCTION GetPalette(w): PaletteHandle
    g.pop_pascal([4])
    if not g.window_palette:
        g.window_palette = g.m.new_handle(16 + 256 * 16)
        g.w16(g.r32(g.window_palette), 256)
    g.set_result(4, g.window_palette)


def _set_entries(g: Game, word: int) -> None:
    """SetEntries(start, count, aTable): count + 1 ColorSpecs (value, r, g, b words) installed
    from index start, or at each spec's value when start is -1. Kept in Game.colours (the
    screen's 256 colours, 16-bit components) for the pictures and the port's start state."""
    start, count, table = g.pop_pascal([2, 2, 4])
    for k in range((count & 0xFFFF) + 1):
        v, r, gg, b = struct.unpack(">HHHH", g.uc.mem_read(table + 8 * k, 8))
        i = (v if start == 0xFFFF else start + k) & 0xFF
        g.colours[i] = (r, gg, b)


TRAPS["_SetEntries"] = _set_entries
TRAPS.update({"_SetPalette": _set_palette, "_NSetPalette": _set_palette, "_GetPalette": _get_palette})
TRAPS["_TestDeviceAttribute"] = _pascal([4, 2], 2, 0x0100)   # BOOLEAN true (high byte)
TRAPS.update({"_OffsetRect": _offset_rect, "_InsetRect": _inset_rect, "_SetRect": _set_rect})


for _name in ("_GetToolTrapAddress", "_GetOSTrapAddress", "_GetTrapAddress", "_NGetTrapAddress"):
    TRAPS[_name] = _os(_get_trap_address)


for _name in ("_Control", "_Status", "_KillIO"):
    TRAPS[_name] = _os(_param_block_ok)


# Traps.a spellings -> the names used in TRAPS
ALIASES = {"_SetItmMark": "_SetItemMark", "_GetItmMark": "_GetItemMark", "_SetItmIcon": "_SetItemIcon",
           "_SetItmStyle": "_SetItemStyle", "_GetItmCmd": "_GetItemCmd", "_SetItmCmd": "_SetItemCmd",
           "_DisposPtr": "_DisposePtr", "_DisposHandle": "_DisposeHandle", "_DisposRgn": "_DisposeRgn",
           "_DisposWindow": "_DisposeWindow", "_BeginUpDate": "_BeginUpdate", "_EndUpDate": "_EndUpdate",
           "_InverRect": "_InvertRect", "_SetRecRgn": "_SetRectRgn", "_SetPBits": "_SetPortBits",
           "_GetRMenu": "_GetMenu", "_GetMenuHandle": "_GetMHandle"}


def parse_keys(spec: str):
    steps = []
    for part in spec.split(","):
        if not part:
            continue
        keys, _, n = part.partition("*")
        steps.append(("" if keys == "-" else keys.replace("+", ""), int(n or 1)))

    def at(frame: int) -> str:
        for keys, n in steps:
            if frame < n:
                return keys
            frame -= n
        return ""
    return at


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("edition")
    ap.add_argument("level", type=int)
    ap.add_argument("--frames", type=int, default=60)
    ap.add_argument("--keys", default="")
    ap.add_argument("--out", type=Path)
    ap.add_argument("--progress", type=int, default=0, help="print where the CPU is every N ticks")
    a = ap.parse_args()
    g = Game(a.edition, a.level)
    g.keys_for_frame = parse_keys(a.keys)
    g.progress = a.progress
    try:
        trace = g.run_level(a.frames)
    except (RuntimeError, UcError, MemoryError) as e:
        pc = g.uc.reg_read(UC_M68K_REG_PC)
        print(f"stopped after {g.frames} frames at {pc:#x} ({g.where(pc)}), tick {g.ticks}: {e}")
        print("  " + " ".join(f"d{i}={g.uc.reg_read(UC_M68K_REG_D0 + i):08x}" for i in range(8)))
        print("  " + " ".join(f"a{i}={g.uc.reg_read(UC_M68K_REG_A0 + i):08x}" for i in range(8)))
        trace = g.trace
    if g.gestalt_asked:
        print("Gestalt selectors asked:", sorted(g.gestalt_asked))
    out = a.out or ROOT / "sources" / "extracted" / a.edition / "traces" / f"level{a.level}.json"
    out.parent.mkdir(parents=True, exist_ok=True)
    out.write_text(json.dumps(trace) + "\n")
    print(f"{len(trace)} frames -> {out}")
    for t in trace[:: max(1, len(trace) // 10)]:
        print(f"  frame {t['frame']}: keys {t['keys'] or '-'} pos ({t['x'] / 32:.2f}, {t['y'] / 32:.2f}) "
              f"v ({t['vx']}, {t['vy']}) form {t['form']} strip {t['strip']:#x} frame {t['anim_frame']}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
