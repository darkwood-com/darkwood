#!/usr/bin/env python3
"""Start the game with the generated start-up (tools/port68k/out/startup.py) and check it against
the original, up to the frame loop.

    nix-shell --run 'python3 -I tools/port68k/boot.py mac-1.1 0'                 # check
    nix-shell --run 'python3 -I tools/port68k/boot.py mac-1.1 0 --free'          # the port's own time
    nix-shell --run 'python3 -I tools/port68k/boot.py mac-1.1 0 --free --frames 599 --keys=...'

Both machines start from the same memory: tools/emu/game.py's Game.prepare() (the application's
CODE, its A5 world, the jump table, the low-memory globals and the screen the System gives it).
The original (Unicorn) runs start-up (3:0x11d8) and setup_level (3:0x141a) until play_level first
enters its frame loop (3:0x812). The port runs the generated routines from the same state, the
Macintosh around them served by tools/emu/game.py's own trap handlers and high-level routines
(the same Python functions act on the port's memory, through MacGlue), so that the one thing
compared is the game's code:
  - by default the port takes the original's time: each of its traps gets the tick count the
    original had at the same trap (the trap log; a different trap word is a failure);
  - --free: the port's own time (Cpu68k.idle, _Delay), as the Godot Original edition runs it.
At 3:0x812 the registers and the 16 MB are compared, except: bytes the original's VBL tasks wrote
(they run between emulation slices, the port's at its idle points), the low-memory Ticks, the
stack below the stack pointer (dead), and q_unpack's decoder buffer (A5-0x6ece: the original
writes code there, the port's q_unpack walks the tree instead).

--frames N then plays the level with the frame port (tools/port68k/out/frame.py) from the port's
own start state and compares the Tiny and the screen with the original's, frame by frame, as
tools/port68k/replay.py does from the original's state. --dump PATH writes that start state.
"""

from __future__ import annotations

import argparse
import hashlib
import json
import os
import pickle
import sys
import zlib
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "tools" / "emu"))
sys.path.insert(0, str(ROOT / "tools" / "port68k"))
sys.path.insert(0, str(ROOT / "tools" / "port68k" / "out"))
import game  # noqa: E402  (puts tools/emu first: its q_unpack.py is the emulator's, not the port)
import importlib.util  # noqa: E402

_spec = importlib.util.spec_from_file_location("q_unpack_port", ROOT / "tools" / "formats" / "q_unpack.py")
qport = importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(qport)
from mac68k import STACK_TOP, STOP  # noqa: E402
from runtime import MAC_TRAPS, Cpu68k, keymap_of, mac_trap  # noqa: E402
from unicorn import UC_HOOK_CODE, UC_HOOK_INTR, UC_HOOK_MEM_WRITE  # noqa: E402
from unicorn.m68k_const import UC_M68K_REG_A0, UC_M68K_REG_D0, UC_M68K_REG_PC, UC_M68K_REG_SR  # noqa: E402

A5 = game.A5
LOOP, LEVEL_OVER, LOOP_TEST = 0x130812, 0x130DFE, 0x130DF6


SETUP_RESUME = 0x13171A                 # setup_level after its call of play_level (3:0x1716)


def resume(c, fn) -> bool:
    """fn (a generated routine of the start-up module), then, each time a routine returns to the
    harness, the routine generated from the address it returned to (a call that ended in a stop
    left its caller's frames on the stack: 3:0x171a in setup_level, 10:0x1118, 3:0x1f9a): True when
    play_level enters its loop (stop 3:0x812, the frame body's turn), False at the harness's own
    return address (STOP)."""
    import frame
    import startup
    c.dispatch, c.stop = startup.dispatch, 0
    fn(c)
    while c.stop == 0:
        back = c.r32(c.a[7] - 4)
        if back == STOP:
            return False
        if back not in startup.TABLE:
            raise RuntimeError(f"no generated routine to resume at {back:#x} (startup.json roots)")
        startup.TABLE[back](c)
    if c.stop != LOOP:
        raise RuntimeError(f"stopped at {c.stop:#x}")
    c.dispatch, c.stop = frame.dispatch, 0
    return True


def next_pass(c) -> bool:
    """After play_level leaves its loop: its tail (3:0xdfe, to its rts, back into setup_level at
    3:0x171a), and on (the same level again, the next one) until play_level enters its loop again
    (True); False when setup_level returns to the harness (a game over)."""
    import startup
    return resume(c, startup.f_3_dfe)


def event_loop(c) -> bool:
    """After a game, main goes on at its event loop (3:0x214c), as game.Game.run_main: True when
    play_level enters its loop again (the demo), False when main returns (its quit flag)."""
    import startup
    return resume(c, startup.f_3_214c)


def level_over(c) -> bool:
    """After a call of the frame body: play_level leaves its loop (3:0xdf6 tst.b A5-0x5897;
    beq 0x812, else 0xdfe: CONFIRMED). The generated f_3_812 stops at the test (frame.json)."""
    return c.stop == LEVEL_OVER or (c.stop == LOOP_TEST and c.r8(A5 - 0x5897) != 0)
MEM = 0x1000000
Q_UNPACK, Q_UNPACK_END = 0x123EC4, 0x12441C


class FakeUc:
    """The few Unicorn calls game.py's trap handlers make, on a Cpu68k."""

    def __init__(self, c: Cpu68k):
        self.c = c
        self.pc = 0

    def reg_read(self, r: int) -> int:
        c = self.c
        if UC_M68K_REG_A0 <= r < UC_M68K_REG_A0 + 8:
            return c.a[r - UC_M68K_REG_A0]
        if UC_M68K_REG_D0 <= r < UC_M68K_REG_D0 + 8:
            return c.d[r - UC_M68K_REG_D0]
        if r == UC_M68K_REG_PC:
            return self.pc
        if r == UC_M68K_REG_SR:
            return 0x2700 | c.fx << 4 | c.fn << 3 | c.fz << 2 | c.fv << 1 | c.fc
        raise KeyError(r)

    def reg_write(self, r: int, v: int) -> None:
        c = self.c
        v &= 0xFFFFFFFF
        if UC_M68K_REG_A0 <= r < UC_M68K_REG_A0 + 8:
            c.a[r - UC_M68K_REG_A0] = v
        elif UC_M68K_REG_D0 <= r < UC_M68K_REG_D0 + 8:
            c.d[r - UC_M68K_REG_D0] = v
        elif r == UC_M68K_REG_PC:
            self.pc = v
        else:
            raise KeyError(r)

    def mem_read(self, a: int, n: int) -> bytes:
        return bytes(self.c.mem[a:a + n])

    def mem_write(self, a: int, data: bytes) -> None:
        self.c.mem[a:a + len(data)] = data

    def emu_stop(self) -> None:          # $A0BD's: nothing to flush here
        pass


class MacGlue:
    """game.py's Macintosh (traps, high-level routines, heap) serving a Cpu68k."""

    def __init__(self, g: game.Game, c: Cpu68k):
        self.g, self.c = g, c
        g.uc = g.m.uc = FakeUc(c)
        c.on_trap = self.trap
        c.on_stub = self.stub
        c.vbl_tasks = g.vbl_tasks
        c.on_sound = g.sound.tick
        c.time_tasks = g.time_tasks
        c.block_sizes = g.m.sizes
        self.tables = qport.Tables(g.ex.name)
        self.loose = False
        self.q_log: list | None = None

    def trap(self, c: Cpu68k, word: int) -> None:
        g = self.g
        if c.trap_log is not None:
            if not c.trap_log:
                raise RuntimeError(f"trap {word:#06x}: the original made no more traps")
            w, ticks = c.trap_log.pop(0)
            if w != word:
                raise RuntimeError(f"trap {word:#06x} where the original called {w:#06x}")
            c.ticks = ticks
        g.ticks = c.ticks
        if word == 0xA976:                       # _GetKeys: the keys the port is given (Cpu68k.keymap,
            return MAC_TRAPS[word](c)            # set per frame as game.py's keys_for_frame), as Godot
        name, fn = g.trap_handler(word)
        if fn is None:
            raise RuntimeError(f"trap {word:#06x} ({name}) not emulated")
        fn(g, word)
        c.ticks = g.ticks
        n, g.pending_vbl = g.pending_vbl, 0
        for _ in range(n):                       # _Delay's ticks: the VBL tasks run, no new tick
            c.vbl(False)
        c.colours = g.colours

    def stub(self, c: Cpu68k, addr: int) -> None:
        g = self.g
        if addr == Q_UNPACK:
            self.loose = True           # D0 may be the original's stack leftover (see q_unpack)
            return self.q_unpack()
        fn = g.hle.get(addr)
        if fn is None:
            raise RuntimeError(f"routine {addr:#x} is not generated and has no runtime")
        g.ticks = c.ticks
        fn()

    def q_unpack(self) -> None:
        """2:0x3ec4 q_unpack(Handle h), by its effect (disassembly 0x3ec4..0x441a): source A5-0x6ed2
        or *h; destination A5-0x6ed6, or *A5-0x6eda, or a new handle of the unpacked size; the
        three table pointers A5-0x6eee / -0x6eea / -0x6ee6 set (0x3f58..0x3f74); the bytes from
        tools/formats/q_unpack.py, with the A5 tables as memory holds them, what follows the destination as the original leaves it
        (copies may write past the end, and read below the start: memory there); D0 the destination handle (-32(a6): the stack's
        leftover when a destination pointer is given, then 0 here)."""
        g, c = self.g, self.c
        h = c.r32(c.a[7] + 4)
        src = c.r32(A5 - 0x6ED2) or c.r32(h)
        head = int.from_bytes(c.mem[src:src + 4], "big")
        size, table = head >> 12, (head >> 9) & 7
        c.w32(A5 - 0x6EEE, A5 - 0x6E9E)
        c.w32(A5 - 0x6EEA, A5 - 0x6E46)
        c.w32(A5 - 0x6EE6, A5 - 0x6DEE + table * 32)
        dst, dh = c.r32(A5 - 0x6ED6), 0
        if not dst:
            dh = c.r32(A5 - 0x6EDA) or g.m.new_handle(size)
            dst = c.r32(dh)
        end = dst + size + qport.SLACK
        low = max(0, dst - 0x10000)
        t = self.tables                         # the A5 tables as memory holds them now (the game
        t.dx = bytes(c.mem[A5 - 0x6E9E:A5 - 0x6E9E + 88])      # changes them: DATA 0 is only the start)
        t.dy = bytes(c.mem[A5 - 0x6E46:A5 - 0x6E46 + 88])
        t.groups = bytes(c.mem[A5 - 0x6DEE:A5 - 0x6DEE + 256])
        out = qport.unpack(bytes(c.mem[src:src + 0x80000]), t, tail=bytes(c.mem[dst + size:end]),
                           before=bytes(c.mem[low:dst]))
        c.mem[dst:end] = out
        # -32(a6), a6 = sp - 4 after link: the stack's leftover there when no handle is used
        c.d[0] = dh or c.r32((c.a[7] - 36) & 0xFFFFFFFF)
        if self.q_log is not None:              # checking: the scratch registers the original left
            if not self.q_log:
                raise RuntimeError("q_unpack: the original made no more calls")
            c.d[0], c.d[1], c.a[0], c.a[1] = self.q_log.pop(0)
            if dh and c.d[0] != dh:
                raise RuntimeError(f"q_unpack returned {c.d[0]:#x}, the handle here is {dh:#x}")
        c.a[7] = (c.a[7] + 4) & 0xFFFFFFFF


def differences(x: bytes, y: bytes, page: int = 4096) -> list[int]:
    """Addresses where x and y differ (pages compared first)."""
    out = []
    for p in range(0, len(x), page):
        if x[p:p + page] != y[p:p + page]:
            out += [k for k in range(p, p + page) if x[k] != y[k]]
    return out


def shell_of(g: game.Game) -> game.Game:
    """A Game sharing nothing mutable with g (its Python-side Macintosh state copied: heap,
    resources handed out, tasks, colours), without its Unicorn: for MacGlue on a Cpu68k that
    starts from g's memory (tools/port68k/verify.py --mac)."""
    import copy
    sh = game.Game.__new__(game.Game)
    sh.__dict__.update({k: copy.copy(v) for k, v in g.__dict__.items() if k not in ("uc", "m")})
    m = game.Mac68k.__new__(game.Mac68k)
    m.__dict__.update({k: copy.copy(v) for k, v in g.m.__dict__.items() if k != "uc"})
    sh.m = m
    sh.hle = {k: (f.__func__.__get__(sh) if getattr(f, "__self__", None) is g else f) for k, f in g.hle.items()}
    for k in ("_intr", "_tick"):
        sh.__dict__.pop(k, None)
    return sh


def screen_md5(read) -> str:
    base, rb, h = (int.from_bytes(read(A5 + o, 4), "big") for o in (-0x10a, -0x112, -0x10e))
    return hashlib.md5(bytes(read(base, rb * h))).hexdigest()


NEW_GAME = (257, 1)                      # the Game menu (MENU 257), its first item: New game


def player_actions(g, new_game: str | None) -> None:
    """A new game as the player starts it: Game > New game, then the name dialog: the name in its
    editable item (5) and OK (1) (DITL 259, 10:0x2866)."""
    if new_game is not None:
        g.menu_choices = [NEW_GAME]
        g.dialog_answers = [{"text": {5: new_game}, "hit": 1}]


def run_original(edition: str, level: int, frames: int, keys, entries: list | None = None,
                 idle_time: bool = True, new_game: str | None = None):
    """The original to the frame loop's first entry (state, trap log), then frames more; time as
    the port keeps it (idle_time, game.Game.idle_time) or a CPU of fixed speed."""
    g = game.Game(edition, level, title=True)       # the title screen runs, as in the port
    g.idle_time = idle_time
    g.keys_for_frame = keys
    log: list[tuple[int, int]] = []
    vbl = {"in": False}
    intr, tick = g._intr, g._tick
    ref: dict = {}

    def logged_intr(uc_, intno, user):
        pc = uc_.reg_read(UC_M68K_REG_PC)
        in_q = Q_UNPACK <= pc < Q_UNPACK_END or g.r32(A5 - 0x6ECE) <= pc < g.r32(A5 - 0x6ECE) + 30000
        if intno == 10 and not vbl["in"] and "mem" not in ref and not in_q:      # q_unpack's are the stub's
            log.append((int.from_bytes(uc_.mem_read(pc, 2), "big"), g.ticks))
        intr(uc_, intno, user)

    dirty: set[int] = set()
    # The bytes a tick changes: the old value of each byte written during it, by the CPU (a write
    # hook, called before the write) or by game.py itself (uc.mem_write), compared after it.
    # Equal to comparing all 16 MB before and after (FURY_CHECK_DIRTY=1 does both and checks).
    olds: dict[int, int] = {}

    def cpu_write(uc_, access, address, size, value, user):
        for k in range(address, address + size):
            if k not in olds:
                olds[k] = uc_.mem_read(k, 1)[0]

    uc_write = g.uc.mem_write

    def py_write(address, data):
        for k in range(address, address + len(data)):
            if k not in olds:
                olds[k] = g.uc.mem_read(k, 1)[0]
        uc_write(address, data)

    check = bool(os.environ.get("FURY_CHECK_DIRTY"))

    def watched_tick(advance: bool = True) -> None:
        if "mem" in ref:
            return tick(advance)
        before = bytes(g.uc.mem_read(0, MEM)) if check else b""
        olds.clear()
        hook = g.uc.hook_add(UC_HOOK_MEM_WRITE, cpu_write)
        g.uc.mem_write = py_write
        vbl["in"] = True
        try:
            tick(advance)
        finally:
            vbl["in"] = False
            g.uc.mem_write = uc_write
            g.uc.hook_del(hook)
        changed = {k for k, v in olds.items() if g.uc.mem_read(k, 1)[0] != v}
        if check:
            full = set(differences(before, bytes(g.uc.mem_read(0, MEM))))
            if full != changed:
                raise RuntimeError(f"tick {g.ticks}: write log {len(changed)} bytes, snapshots {len(full)}")
        dirty.update(changed)

    g._intr, g._tick = logged_intr, watched_tick
    if entries is not None:
        import startup
        known = set(startup.TABLE)
        count = g._count_block

        def block(uc, address, size, user):
            count(uc, address, size, user)
            if address in known and not vbl["in"] and "mem" not in ref and g._slicing:
                entries.append((address, tuple(uc.reg_read(UC_M68K_REG_D0 + i) for i in range(8))
                                + tuple(uc.reg_read(UC_M68K_REG_A0 + i) for i in range(8))))
        g._count_block = block
    g.uc.hook_del(g.intr_hook)
    g.intr_hook = g.uc.hook_add(UC_HOOK_INTR, logged_intr)
    g.prepare()
    start = bytes(g.uc.mem_read(0, MEM))

    def at_loop(uc, address, size, _):
        if "mem" in ref:
            return
        ref.update(mem=bytes(uc.mem_read(0, MEM)), ticks=g.ticks,
                   d=[uc.reg_read(UC_M68K_REG_D0 + i) for i in range(8)],
                   a=[uc.reg_read(UC_M68K_REG_A0 + i) for i in range(8)], sr=uc.reg_read(UC_M68K_REG_SR))

    g.uc.hook_add(UC_HOOK_CODE, at_loop, begin=LOOP, end=LOOP)
    q_log: list[tuple[int, ...]] = []           # the scratch registers each q_unpack call leaves
    q_at: dict = {}

    def q_entry(uc, address, size, _):
        if "mem" in ref or q_at:
            return
        sp = uc.reg_read(UC_M68K_REG_A0 + 7)
        q_at["sp"] = sp
        q_at["hook"] = uc.hook_add(UC_HOOK_CODE, q_return, begin=g.r32(sp), end=g.r32(sp))

    def q_return(uc, address, size, _):
        if uc.reg_read(UC_M68K_REG_A0 + 7) != q_at.get("sp", -1) + 4:
            return
        uc.hook_del(q_at.pop("hook"))
        q_at.clear()
        q_log.append(tuple(uc.reg_read(r) for r in (UC_M68K_REG_D0, UC_M68K_REG_D0 + 1,
                                                    UC_M68K_REG_A0, UC_M68K_REG_A0 + 1)))
    g.uc.hook_add(UC_HOOK_CODE, q_entry, begin=Q_UNPACK, end=Q_UNPACK)
    ref["q_log"] = q_log
    screens: list[str] = []
    ref["level_over"] = []                      # the frames at whose end the loop is left
    g.uc.hook_add(UC_HOOK_CODE, lambda uc, a, s, _: ref["level_over"].append(len(screens) - 1), begin=LEVEL_OVER,
                  end=LEVEL_OVER)
    g.uc.hook_add(UC_HOOK_CODE, lambda uc, a, s, _: screens.append(screen_md5(uc.mem_read)), begin=0x130DF2, end=0x130DF2)
    g.max_frames = max(frames, 1)
    try:
        def at_startup():
            ref["startup"] = (bytes(g.uc.mem_read(0, MEM)), [g.uc.reg_read(UC_M68K_REG_D0 + i) for i in range(8)],
                              [g.uc.reg_read(UC_M68K_REG_A0 + i) for i in range(8)], len(log))

        def at_end():                                                            # setup_level returned
            ref["end"] = (bytes(g.uc.mem_read(0, MEM)), [g.uc.reg_read(UC_M68K_REG_D0 + i) for i in range(8)],
                          [g.uc.reg_read(UC_M68K_REG_A0 + i) for i in range(8)])
        g.after_game = True
        player_actions(g, new_game)
        g.run_main(5_000 + 20 * frames, at_startup, at_end, new_game is not None)
    except game.FrameLimit:
        pass
    ref["budget_ticks"] = g.budget_ticks
    ref["sound"] = {chan: (bytes(out), g.sound.rates.get(chan, 0)) for chan, out in g.sound.out.items()}
    trace = [{"x": s16(t["x"]), "y": s16(t["y"]), "vx": s16(t["vx"]), "vy": s16(t["vy"]), "form": t["form"]}
             for t in g.trace]
    for t, h in zip(trace, screens):
        t["screen"] = h
    return start, ref, log, dirty, trace[:frames]


def compare_sound(theirs: dict, sm, wav: Path | None) -> bool:
    """The samples each Sound Manager channel played (game.py SoundManager.out), the port's against
    the original's over the length both played (the original runs on a little past the last
    frame); wav: the port's as WAV files there."""
    ok = True
    for chan, out in sorted(sm.out.items()):
        mine = bytes(out)
        ref, rate = theirs.get(chan, (b"", 0))
        n = min(len(mine), len(ref))
        same = mine[:n] == ref[:n] and n > 0
        loud = sum(1 for b in mine if abs(b - 0x80) > 2)
        print(f"sound, channel {chan:#x} at {sm.rates.get(chan, 0) / 65536:.1f} Hz: {len(mine)} samples "
              f"({loud} not silent), {'the same as' if same else 'DIFFERENT from'} the original's over {n}")
        ok = ok and same
        if wav:
            import wave
            wav.mkdir(parents=True, exist_ok=True)
            with wave.open(str(wav / f"channel_{chan:x}.wav"), "wb") as w:
                w.setnchannels(1)
                w.setsampwidth(1)
                w.setframerate(round(sm.rates.get(chan, 0) / 65536) or 11127)
                w.writeframes(mine)
    return ok


def cached_original(edition: str, level: int, frames: int, keys: str, entries: list | None, fresh: bool,
                    idle_time: bool = True, new_game: str | None = None):
    """run_original, kept once per level, frames, keys and whether entries are logged, in
    sources/extracted/<edition>/traces/boot/ (local only, like everything extracted). The key
    includes what the run depends on: tools/emu/game.py, mac68k.py, run_original's own code, and
    for entries the generated start-up's routine table; any change runs the original again."""
    import inspect
    h = hashlib.sha256()
    for p in (ROOT / "tools" / "emu" / "game.py", ROOT / "tools" / "emu" / "mac68k.py"):
        h.update(p.read_bytes())
    h.update(inspect.getsource(run_original).encode())
    h.update(repr((edition, level, frames, keys, entries is not None, idle_time, new_game)).encode())
    if entries is not None:
        import startup
        h.update(repr(sorted(startup.TABLE)).encode())
    path = ROOT / "sources" / "extracted" / edition / "traces" / "boot" / f"{level}-{h.hexdigest()[:16]}.pkl.z"
    if path.exists() and not fresh:
        start, ref, log, dirty, trace, logged = pickle.loads(zlib.decompress(path.read_bytes()))
        if entries is not None:
            entries.extend(logged)
        print(f"original: from {path.relative_to(ROOT)}")
        return start, ref, log, dirty, trace
    got = run_original(edition, level, frames, game.parse_keys(keys), entries, idle_time, new_game)
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_bytes(zlib.compress(pickle.dumps((*got, entries)), 1))
    return got


def s16(v: int) -> int:
    v &= 0xFFFF
    return v - 0x10000 if v & 0x8000 else v


def boot_port(edition: str, level: int, keys, log, start: bytes | None = None, entries: list | None = None,
              q_log: list | None = None, new_game: str | None = None):
    """The port from Game.prepare()'s memory to 3:0x812: (cpu, glue)."""
    import startup
    g = game.Game(edition, level, title=True)       # the title screen runs, as in the port
    g.keys_for_frame = keys
    g.prepare()
    mem = bytearray(g.uc.mem_read(0, MEM))
    if start is not None and bytes(mem) != start:
        raise RuntimeError("the two machines do not start from the same memory")
    c = Cpu68k(mem)
    glue = MacGlue(g, c)
    c.dispatch = startup.dispatch
    if entries is not None:
        vbl = c.vbl

        def quiet_vbl(advance):
            c.in_vbl = True
            try:
                vbl(advance)
            finally:
                c.in_vbl = False
        c.vbl, c.in_vbl = quiet_vbl, False
        for addr, fn in startup.TABLE.items():
            def wrapped(cpu, fn=fn, addr=addr):
                if not cpu.in_vbl:
                    entries.append((addr, tuple(cpu.d) + tuple(cpu.a), glue.loose))
                    glue.loose = False
                fn(cpu)
            setattr(startup, fn.__name__, wrapped)
            startup.TABLE[addr] = wrapped
    c.trap_log = list(log) if log is not None else None
    glue.q_log = list(q_log) if q_log is not None else None
    c.keymap = keymap_of(keys(0))
    c.a[7] = STACK_TOP - 4                       # main (3:0x20ee), as game.Game.run_main
    c.w32(c.a[7], STOP)
    c.a[5] = A5
    startup.f_3_20ee(c)
    if c.stop != game.Game.MAIN_CALLS_STARTUP:
        raise RuntimeError(f"main did not reach its call of start-up (stop {c.stop:#x})")
    c.stop = 0
    player_actions(glue.g, new_game)
    for entry, fn in ((0x11D8, startup.f_3_11d8), (0x141A, startup.f_3_141a)):
        if entry == 0x141A and new_game is not None:   # main's event loop: the game starts itself
            if not resume(c, startup.f_3_214c):
                raise RuntimeError("main returned without a game starting")
            c.dispatch, c.stop = startup.dispatch, LOOP
            break
        sp = c.a[7]                              # called from main's stack, STOP as the return
        c.a[7] = sp - 4
        c.w32(c.a[7], STOP)
        if entry == 0x141A:
            game.enter_level(level, c.w8, c.w16)
        fn(c)
        if entry == 0x11D8 and (c.stop or c.a[7] != sp):
            raise RuntimeError(f"start-up did not return (stop {c.stop:#x}, a7 {c.a[7]:#x})")
        if entry == 0x11D8:
            glue.startup = (bytes(c.mem), list(c.d), list(c.a))
    if c.stop != LOOP:
        raise RuntimeError(f"setup_level returned without reaching the frame loop (stop {c.stop:#x})")
    c.stop = 0
    return c, glue


def compare(where, mine, md, ma, theirs, td, ta, dirty, buf, show) -> bool:
    """Registers and memory, the bytes the module docstring lists left out."""
    sp = min(ma[7], ta[7])
    skip = lambda k: (k in dirty or 0x16A <= k < 0x16E or STACK_TOP - 0x20000 <= k < sp  # noqa: E731
                      or buf <= k < buf + 30000)
    diff = [k for k in differences(mine, theirs) if not skip(k)]
    bad_regs = [f"d{i} {md[i]:#x}/{td[i]:#x}" for i in range(8) if md[i] != td[i]]
    bad_regs += [f"a{i} {ma[i]:#x}/{ta[i]:#x}" for i in range(8) if ma[i] != ta[i]]
    print(f"{where}: registers {bad_regs or 'identical'}; {len(diff)} bytes differ "
          f"({len(dirty)} written by the original's VBL tasks left out)")
    runs: list[list[int]] = []
    for k in diff:
        if runs and k <= runs[-1][1] + 8:
            runs[-1][1] = k
        else:
            runs.append([k, k])
    for s, e in runs[:show]:
        n = min(e - s + 1, 12)
        print(f"  {s:#x}..{e:#x} ({e - s + 1}): port {mine[s:s + n].hex()} original {theirs[s:s + n].hex()}")
    return not diff and not bad_regs


def main() -> int:
    import faulthandler
    import signal
    faulthandler.register(signal.SIGUSR1)              # kill -USR1: where the port is
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("edition")
    ap.add_argument("level", type=int)
    ap.add_argument("--free", action="store_true", help="the port's own time, not the original's")
    ap.add_argument("--frames", type=int, default=0)
    ap.add_argument("--keys", default="")
    ap.add_argument("--show", type=int, default=12)
    ap.add_argument("--dump", type=Path)
    ap.add_argument("--native", action="store_true", help="the Native rewrites (tools/native/) stand for their "
                    "generated routines in play: checked against the original itself")
    ap.add_argument("--wav", type=Path, help="write the sound the port played, a WAV per channel, there")
    ap.add_argument("--lockstep", action="store_true", help="also compare the routine entries, in order, "
                    "with their registers: the first that differs")
    ap.add_argument("--fresh", action="store_true", help="run the original again even if its run is cached")
    ap.add_argument("--new-game", metavar="NAME", help="no level chosen: Game > New game, the name dialog "
                    "answered with NAME and OK, as a player starts a game (the level argument is ignored)")
    ap.add_argument("--time", choices=["idle", "cpu"], default="idle", help="the original's time: idle (default), "
                    "a tick where the code waits for the vertical blank, as the port; cpu: a 68040 of fixed speed")
    a = ap.parse_args()
    keys = game.parse_keys(a.keys)
    theirs_e: list | None = [] if a.lockstep else None
    mine_e: list | None = [] if a.lockstep else None
    start, ref, log, dirty, trace = cached_original(a.edition, a.level, a.frames, a.keys, theirs_e, a.fresh,
                                                    a.time == "idle", a.new_game)
    print(f"original: frame loop entered at tick {ref['ticks']}, {len(log)} traps"
          + (f"; {ref.get('budget_ticks', 0)} ticks from the CPU budget" if a.time == "idle" else ""))
    c, glue = boot_port(a.edition, a.level, keys, None if a.free else log, start, mine_e,
                        None if a.free else ref["q_log"], a.new_game)
    if a.lockstep:
        names = ["d%d" % i for i in range(8)] + ["a%d" % i for i in range(8)]
        aligned, j = [], 0              # the original also logs entries reached by a branch: skipped
        for x in mine_e:
            k = j
            while k < len(theirs_e) and k < j + 4 and theirs_e[k][0] != x[0]:
                k += 1
            if k >= len(theirs_e) or theirs_e[k][0] != x[0]:
                aligned.append((x, theirs_e[j] if j < len(theirs_e) else (0, x[1])))
                break
            aligned.append((x, theirs_e[k]))
            j = k + 1
        keep = [i for i in range(16) if i not in (1, 8, 9)]   # d1 a0 a1: scratch (q_unpack's leftovers)
        for k, (x, y) in enumerate(aligned):
            if x[0] != y[0] or any(x[1][i] != y[1][i] for i in keep if not (i == 0 and x[2])):
                where = lambda e: f"{(e - 0x100000) >> 16}:{e & 0xFFFF:#x}"  # noqa: E731
                print(f"routine entry {k}: port {where(x[0])}, original {where(y[0])}; registers "
                      + ", ".join(f"{names[i]} {x[1][i]:#x}/{y[1][i]:#x}" for i in range(16) if x[1][i] != y[1][i]))
                for j in range(max(0, k - 6), k):
                    print(f"   before: {where(mine_e[j][0])}")
                break
        else:
            print(f"lockstep: {len(aligned)} routine entries alike ({len(mine_e)} in the port, {len(theirs_e)} logged in the original)")
            rest = [where(e[0]) for e in theirs_e[j:j + 12]] if (where := lambda e: f"{(e - 0x100000) >> 16}:{e & 0xFFFF:#x}") else []
            if rest:
                print(f"  the original goes on with {len(theirs_e) - j}: {' '.join(rest)}")
            if mine_e:
                print(f"  the port's last: {' '.join(where(e[0]) for e in mine_e[-6:])}")
    if c.trap_log:
        print(f"  the port made {len(log) - len(c.trap_log)} of the original's {len(log)} traps")
    print(f"port: frame loop entered at tick {c.ticks}")

    buf = c.r32(A5 - 0x6ECE)
    sm, sd, sa, _ = ref["startup"]
    pm, pd, pa = glue.startup
    ok1 = compare("after start-up (3:0x11d8 returned)", pm, pd, pa, sm, sd, sa, dirty, buf, a.show)
    ok = compare("at 3:0x812", bytes(c.mem), c.d, c.a, ref["mem"], ref["d"], ref["a"], dirty, buf, a.show) and ok1

    if a.dump:
        a.dump.parent.mkdir(parents=True, exist_ok=True)
        a.dump.with_suffix(".mem").write_bytes(zlib.compress(bytes(c.mem), 6))
        meta = {"about": "the port's own state when the frame loop is first entered (tools/port68k/boot.py)",
                "level": a.level, "frame": 0, "d": c.d, "a": c.a,
                "flags": {"x": c.fx, "n": c.fn, "z": c.fz, "v": c.fv, "c": c.fc},
                "ticks": c.ticks, "vbl_tasks": list(c.vbl_tasks),
                "time_tasks": {str(k): v for k, v in c.time_tasks.items()},
                "block_sizes": {str(k): v for k, v in c.block_sizes.items()},
                "colours": list(glue.g.colours), "keys": a.keys, "trace": trace, "new_game": a.new_game}
        a.dump.with_suffix(".json").write_text(json.dumps(meta) + "\n")
        print(f"start state -> {a.dump}.mem / .json")

    if a.frames:
        import frame
        if a.native:                             # the Native rewrites stand for their routines
            sys.path.insert(0, str(ROOT / "tools" / "native"))
            import objects
            import tiny
            import behaviour
            import sound
            objects.install(frame)
            tiny.install(frame)
            behaviour.install(frame)
            sound.install(frame)
            for addr, fn in list(frame.TABLE.items()):   # dispatch's table (callbacks) too
                frame.TABLE[addr] = getattr(frame, fn.__name__, fn)
        c.dispatch = frame.dispatch
        # traps and high-level routines stay tools/emu/game.py's through play, as for the
        # original (a level may load data while it is played: 5:0x1efc on level 105)
        c.on_trap, c.on_stub, c.trap_log, glue.q_log = glue.trap, glue.stub, None, None
        c.colours = list(glue.g.colours)
        first_bad, ended = None, None
        for f in range(len(trace)):
            c.keymap = keymap_of(keys(f))
            frame.f_3_812(c)
            got = {k: s16(c.r16(A5 + o)) for k, o in (("x", -0x51bc), ("y", -0x51ba), ("vx", -0x542a), ("vy", -0x5428))}
            got["form"] = c.r16(A5 - 0x585a)
            if "screen" in trace[f]:
                got["screen"] = screen_md5(lambda p, n: c.mem[p:p + n])
            if got != trace[f] and first_bad is None:
                first_bad = f
                print(f"frame {f}: port {got}\n         original {trace[f]}")
            if level_over(c) and first_bad is None:
                theirs = [x for x in ref.get("level_over", []) if x >= 0]
                if f not in theirs:
                    first_bad = f
                    print(f"frame {f}: the port leaves play_level's loop, the original "
                          + (f"at frames {theirs[:6]}" if theirs else "does not"))
                    break
                level = c.r16(A5 - 0x544A)
                c.keymap = keymap_of(keys(f + 1))      # game.py's frame count has moved on at 0xdf2
                if not next_pass(c):
                    print(f"frame {f}: play_level's loop is left and setup_level returns: compared up to here")
                    ended = {"frame": f, "md5": hashlib.md5(bytes(c.mem)).hexdigest(), "d": list(c.d), "a": list(c.a)}
                    if "end" not in ref:
                        first_bad = f
                        print("  the original's setup_level did not return")
                    elif not compare("where setup_level returns", bytes(c.mem), c.d, c.a, *ref["end"], dirty,
                                     c.r32(A5 - 0x6ECE), a.show):
                        first_bad = f
                    if first_bad is not None or not event_loop(c):
                        break
                    print(f"frame {f}: main's event loop, then play_level's loop again (level "
                          f"{c.r16(A5 - 0x544A)}, demo flag {c.r8(A5 - 0x3B25)}), tick {c.ticks}")
                    continue
                print(f"frame {f}: play_level's loop is left, as in the original; setup_level goes on "
                      f"into level {c.r16(A5 - 0x544A)}, tick {c.ticks}")
                continue
            if first_bad is not None:
                break
        print(f"frames: the port matches the original on all {f + 1}" if first_bad is None
              else f"frames: first difference at frame {first_bad}")
        if first_bad is None and not compare_sound(ref.get("sound", {}), glue.g.sound, a.wav):
            first_bad = f
        ok = ok and first_bad is None if not a.free else first_bad is None
        if a.dump and ended:                      # where setup_level returned, for test_boot.gd
            meta = json.loads(a.dump.with_suffix(".json").read_text())
            meta["end"] = ended
            a.dump.with_suffix(".json").write_text(json.dumps(meta) + "\n")
    return 0 if ok else 1


if __name__ == "__main__":
    sys.exit(main())
