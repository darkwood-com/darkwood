#!/usr/bin/env python3
"""Play a level with the generated frame body alone and compare with the original, frame by frame.

    nix-shell --run 'python3 -I tools/port68k/replay.py mac-1.1 0 --frames 300 --keys=-*20,R*60,U*15'
    nix-shell --run 'python3 -I tools/port68k/replay.py mac-1.1 0 --frames 2 --dump godot/assets/mac-1.1/play/level0'

The original (tools/emu/game.py, Unicorn) plays the level with the scripted keys and records,
at each frame's end (3:0xdf2), the Tiny's position, speed and form, and the screen's MD5. The port starts from the
original's state when frame --start begins (at 3:0x812: memory, registers, VBL and Time Manager
tasks, heap block sizes, the colours installed), and from there only the generated frame body
(tools/port68k/out/frame.py, recipe tools/port68k/frame.json) runs, one call per frame, its
registers carried from one frame to the next as the loop carries them. Nothing of the original
runs any more: its time is the port's (Cpu68k.idle), its keys the script's.

--dump PATH writes that start state for the Godot Original edition (PATH.mem: zlib of the 16 MB,
PATH.json: the rest, with the original's trace for its test). Both are the game's own data in
memory: under godot/assets (ignored by Git), never committed.
"""

from __future__ import annotations

import argparse
import hashlib
import json
import sys
import zlib
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "tools" / "emu"))
sys.path.insert(0, str(ROOT / "tools" / "port68k"))
sys.path.insert(0, str(ROOT / "tools" / "port68k" / "out"))
import game  # noqa: E402
from runtime import Cpu68k, keymap_of, mac_trap  # noqa: E402
from unicorn import UC_HOOK_CODE  # noqa: E402
from unicorn.m68k_const import UC_M68K_REG_A0, UC_M68K_REG_D0, UC_M68K_REG_SR  # noqa: E402

A5 = game.A5
LOOP, LEVEL_OVER = 0x130812, 0x130DFE
FIELDS = ("x", "y", "vx", "vy", "form")
OFFSETS = {"x": -0x51bc, "y": -0x51ba, "vx": -0x542a, "vy": -0x5428, "form": -0x585a}


def s16(v: int) -> int:
    v &= 0xFFFF
    return v - 0x10000 if v & 0x8000 else v


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("edition")
    ap.add_argument("level", type=int)
    ap.add_argument("--frames", type=int, default=120)
    ap.add_argument("--keys", default="")
    ap.add_argument("--start", type=int, default=1, help="frame the port starts at")
    ap.add_argument("--dump", type=Path)
    ap.add_argument("--module", default="frame")
    a = ap.parse_args()
    keys = game.parse_keys(a.keys)
    mod = __import__(a.module)

    g = game.Game(a.edition, a.level)
    g.keys_for_frame = keys
    uc = g.uc
    start: dict = {}

    def on_loop(uc_, address, size, _):
        if start or g.frames < a.start:
            return
        start.update(frame=g.frames, mem=bytearray(uc.mem_read(0, 0x1000000)), sizes=dict(g.m.sizes),
                     ticks=g.ticks, vbl=list(g.vbl_tasks), time=dict(g.time_tasks), colours=list(g.colours),
                     d=[uc.reg_read(UC_M68K_REG_D0 + i) for i in range(8)],
                     a=[uc.reg_read(UC_M68K_REG_A0 + i) for i in range(8)], sr=uc.reg_read(UC_M68K_REG_SR))

    uc.hook_add(UC_HOOK_CODE, on_loop, begin=LOOP, end=LOOP)
    screens: list[str] = []                       # the screen's MD5 at each frame's end (3:0xdf2)

    def screen_md5(read) -> str:
        base, rb, h = (int.from_bytes(read(A5 + o, 4), "big") for o in (-0x10a, -0x112, -0x10e))
        return hashlib.md5(bytes(read(base, rb * h))).hexdigest()

    def on_frame_end(uc_, address, size, _):
        screens.append(screen_md5(uc.mem_read))

    uc.hook_add(UC_HOOK_CODE, on_frame_end, begin=0x130DF2, end=0x130DF2)
    trace = g.run_level(a.frames)
    f0 = start["frame"]
    ref = [{k: (s16(t[k]) if k != "form" else t[k]) for k in FIELDS} for t in trace[f0:]]
    for r, h in zip(ref, screens[f0:]):
        r["screen"] = h
    print(f"original: {len(trace)} frames; the port starts at frame {f0}")

    if a.dump:
        a.dump.parent.mkdir(parents=True, exist_ok=True)
        a.dump.with_suffix(".mem").write_bytes(zlib.compress(bytes(start["mem"]), 6))
        sr = start["sr"]
        meta = {"about": "the original's state when frame %d begins (tools/port68k/replay.py)" % f0,
                "level": a.level, "frame": f0, "d": start["d"], "a": start["a"],
                "flags": {"x": sr >> 4 & 1, "n": sr >> 3 & 1, "z": sr >> 2 & 1, "v": sr >> 1 & 1, "c": sr & 1},
                "ticks": start["ticks"], "vbl_tasks": start["vbl"],
                "time_tasks": {str(k): v for k, v in start["time"].items()},
                "block_sizes": {str(k): v for k, v in start["sizes"].items()},
                "colours": start["colours"], "keys": a.keys, "trace": ref}
        a.dump.with_suffix(".json").write_text(json.dumps(meta) + "\n")
        print(f"start state -> {a.dump}.mem / .json")

    c = Cpu68k(bytearray(start["mem"]))
    c.on_trap = mac_trap
    c.block_sizes = dict(start["sizes"])
    c.ticks = start["ticks"]
    c.vbl_tasks = list(start["vbl"])
    c.time_tasks = dict(start["time"])
    c.colours = list(start["colours"])
    c.dispatch = mod.dispatch
    c.d, c.a = list(start["d"]), list(start["a"])
    first_bad = None
    for f in range(len(ref)):
        c.keymap = keymap_of(keys(f0 + f))
        mod.f_3_812(c)
        mine = {k: (s16(c.r16(A5 + OFFSETS[k])) if k != "form" else c.r16(A5 + OFFSETS[k])) for k in FIELDS}
        mine["screen"] = screen_md5(lambda p, n: c.mem[p:p + n])
        if "screen" not in ref[f]:                 # the run's last frame: stopped before its hash
            mine.pop("screen")
        same = mine == ref[f]
        if not same and first_bad is None:
            first_bad = f0 + f
        if f % 30 == 0 or not same:
            print(f"frame {f0 + f}: keys {keys(f0 + f) or '-'} {mine}" + ("" if same else f"  original {ref[f]}"))
        if c.stop == LEVEL_OVER or (c.stop == 0x130DF6 and c.r8(A5 - 0x5897) != 0) or (first_bad is not None and f0 + f > first_bad + 3):
            break
    print("the port matches the original on every frame" if first_bad is None
          else f"first difference at frame {first_bad}")
    return 0 if first_bad is None else 1


if __name__ == "__main__":
    sys.exit(main())
