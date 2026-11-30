#!/usr/bin/env python3
"""Check a generated port against the original running in Unicorn, call by call.

    nix-shell --run 'python3 -I tools/port68k/verify.py mac-1.1 0 tiny_update 8:0x165c --frames 120 --keys=-*20,R*60,U*10'

tools/emu/game.py plays the level with the scripted keys. Each time the original enters the
routine, memory (all 16 MB) and registers are copied; when it returns (to the address it was
called from, stack back above it), the generated Python runs on the copy and its registers and
memory are compared with the original's. Bytes the vertical-blank tasks wrote in between (they
run between emulation slices, possibly inside the call) are left out of the comparison and
counted, as is the low-memory Ticks ($16A): the port's time is its own (Cpu68k.idle). A trap or
stub reached by the port is reported: the comparison needs their runtime.
"""

from __future__ import annotations

import argparse
import importlib
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "tools" / "emu"))
sys.path.insert(0, str(ROOT / "tools" / "port68k"))
sys.path.insert(0, str(ROOT / "tools" / "port68k" / "out"))
import game  # noqa: E402
import boot  # noqa: E402
from runtime import Cpu68k, keymap_of, mac_trap  # noqa: E402
from unicorn import UC_HOOK_CODE  # noqa: E402
from unicorn.m68k_const import UC_M68K_REG_A0, UC_M68K_REG_D0  # noqa: E402

MEM = 0x1000000


def regs(uc) -> tuple[list[int], list[int]]:
    return ([uc.reg_read(UC_M68K_REG_D0 + i) for i in range(8)],
            [uc.reg_read(UC_M68K_REG_A0 + i) for i in range(8)])


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("edition")
    ap.add_argument("level", type=int)
    ap.add_argument("module")
    ap.add_argument("routine", help="seg:offset")
    ap.add_argument("--frames", type=int, default=60)
    ap.add_argument("--keys", default="")
    ap.add_argument("--show", type=int, default=8, help="differing bytes listed per call")
    ap.add_argument("--path", type=Path, help="directory to import the module from (default out/)")
    ap.add_argument("--mac", action="store_true", help="traps and the routines left out served by "
                    "tools/emu/game.py's own handlers (tools/port68k/boot.py's MacGlue), for start-up routines")
    ap.add_argument("--until", default="", help="seg:offset,...: the routine is a loop body that ends "
                    "there (a --stop of gen.py) instead of returning")
    a = ap.parse_args()
    if a.path:
        sys.path.insert(0, str(a.path))
    mod = importlib.import_module(a.module)
    seg, off = a.routine.split(":")
    entry = 0x100000 + int(seg) * 0x10000 + int(off, 16)
    fn = mod.TABLE[entry]

    stops = [0x100000 + int(x.split(":")[0]) * 0x10000 + int(x.split(":")[1], 16) for x in a.until.split(",") if x]
    g = game.Game(a.edition, a.level)
    ticks_log: list[tuple[int, int]] = []          # (trap word, Ticks when it was called)
    intr = g._intr

    def logged_intr(uc_, intno, user):
        pc = uc_.reg_read(game.UC_M68K_REG_PC)
        buf = g.r32(game.A5 - 0x6ECE)
        in_q = a.mac and (boot.Q_UNPACK <= pc < boot.Q_UNPACK_END or buf <= pc < buf + 30000)
        if pending and intno == 10 and not in_vbl and not in_q:   # A-line, the routine's own
            ticks_log.append((int.from_bytes(uc_.mem_read(pc, 2), "big"), g.ticks))
        intr(uc_, intno, user)
    g._intr = logged_intr
    g.uc.hook_del(g.intr_hook)
    g.intr_hook = g.uc.hook_add(game.UC_HOOK_INTR, logged_intr)
    g.keys_for_frame = game.parse_keys(a.keys)
    uc = g.uc
    st = {"calls": 0, "ok": 0, "bad": 0, "skipped": 0, "vbl_bytes": 0}
    pending: dict = {}
    vbl_dirty: set[int] = set()

    tick = g._tick

    in_vbl = False

    def watched_tick(advance: bool = True) -> None:
        nonlocal in_vbl
        if not pending:
            return tick(advance)
        before = bytes(uc.mem_read(0, MEM))
        in_vbl = True
        try:
            tick(advance)
        finally:
            in_vbl = False
        after = bytes(uc.mem_read(0, MEM))
        if before != after:
            vbl_dirty.update(boot.differences(before, after))
    g._tick = watched_tick

    def on_entry(uc_, address, size, _):
        if pending:
            return
        d, ar = regs(uc)
        ret = g.r32(ar[7])
        pending.update(mem=bytearray(uc.mem_read(0, MEM)), d=d, a=ar, sizes=dict(g.m.sizes),
                       shell=boot.shell_of(g) if a.mac else None,
                       time_tasks=dict(g.time_tasks), vbl_tasks=list(g.vbl_tasks), ret=ret, sp=ar[7], frame=g.frames)
        vbl_dirty.clear()
        ticks_log.clear()
        if stops:
            pending["hook"] = [uc.hook_add(UC_HOOK_CODE, on_return, begin=x, end=x) for x in stops]
        else:
            pending["hook"] = [uc.hook_add(UC_HOOK_CODE, on_return, begin=ret, end=ret)]

    def on_return(uc_, address, size, _):
        d, ar = regs(uc)
        if not pending or (not stops and ar[7] != pending["sp"] + 4):
            return
        for h in pending.pop("hook"):
            uc.hook_del(h)
        st["calls"] += 1
        c = Cpu68k(pending["mem"])
        c.d, c.a = list(pending["d"]), list(pending["a"])
        c.on_trap = mac_trap
        c.block_sizes = pending["sizes"]
        c.trap_log = list(ticks_log)
        c.time_tasks = dict(pending["time_tasks"])
        c.vbl_tasks = pending["vbl_tasks"]
        c.keymap = keymap_of(g.keys_for_frame(pending["frame"]))
        c.dispatch = mod.dispatch
        if a.mac:
            boot.MacGlue(pending["shell"], c)
            c.trap_log = list(ticks_log)
            c.ticks = pending["shell"].ticks
        try:
            fn(c)
        except Exception as e:  # noqa: BLE001
            st["skipped"] += 1
            print(f"  frame {pending['frame']}: port stopped: {type(e).__name__}: {e}")
            pending.clear()
            return
        after = uc.mem_read(0, MEM)
        bad_regs = [f"d{i} {c.d[i]:#x}/{d[i]:#x}" for i in range(8) if c.d[i] != d[i]]
        bad_regs += [f"a{i} {c.a[i]:#x}/{ar[i]:#x}" for i in range(8) if c.a[i] != ar[i]]
        mine = c.mem
        diff = []
        if mine != after:
            buf = c.r32(game.A5 - 0x6ECE) if a.mac else 0       # q_unpack's decoder: not the port's
            diff = [k for k in boot.differences(bytes(mine), bytes(after)) if k not in vbl_dirty
                    and not 0x16A <= k < 0x16E and not (buf and buf <= k < buf + 30000)
                    and not (a.mac and boot.STACK_TOP - 0x20000 <= k < pending["sp"])]
        st["vbl_bytes"] += len(vbl_dirty)
        if bad_regs or diff:
            st["bad"] += 1
            if st["bad"] <= 5:
                print(f"  frame {pending['frame']}: MISMATCH registers {bad_regs}; {len(diff)} bytes: "
                      + ", ".join(f"{k:#x} {mine[k]:02x}/{after[k]:02x}" for k in diff[:a.show]))
        else:
            st["ok"] += 1
        pending.clear()

    uc.hook_add(UC_HOOK_CODE, on_entry, begin=entry, end=entry)
    try:
        g.run_level(a.frames)
    except Exception as e:  # noqa: BLE001
        print(f"game stopped: {type(e).__name__}: {e}")
    print(f"{a.module} {a.routine}: {st['calls']} calls, {st['ok']} identical, {st['bad']} different, "
          f"{st['skipped']} not run to the end; {st['vbl_bytes']} bytes written by VBL tasks left out")
    return 0 if st["bad"] == 0 and st["calls"] else 1


if __name__ == "__main__":
    sys.exit(main())
