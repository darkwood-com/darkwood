#!/usr/bin/env python3
"""Add to a recipe the routines the original executes while playing (for gen.py's closure).

    nix-shell --run 'python3 -I tools/port68k/discover.py tools/port68k/frame.json mac-1.1 0 --frames 300 --keys=...'

Calls through registers (function pointers, the jump table as data) cannot be followed by
reading the code: this plays the level in tools/emu/game.py and records every known routine
entry (Ghidra's, CODE_*.functions.json) that runs from frame 1 on (--startup: before the frame
loop is first entered). Those not yet in the recipe's "roots" are added (sorted, with the run that found them).
"""

from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "tools" / "emu"))
import game  # noqa: E402
from unicorn import UC_HOOK_BLOCK  # noqa: E402


def name(a: int) -> str:
    return f"{(a - 0x100000) >> 16}:{a & 0xFFFF:#x}"


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("recipe", type=Path)
    ap.add_argument("edition")
    ap.add_argument("level", help="a level, or several separated by commas (each run in turn)")
    ap.add_argument("--frames", type=int, default=300)
    ap.add_argument("--keys", default="")
    ap.add_argument("--startup", action="store_true", help="record start-up instead: everything that runs "
                    "before the frame loop is first entered (3:0x812)")
    ap.add_argument("--title", action="store_true", help="run the title screen (10:0x5b9a) instead of skipping it")
    ap.add_argument("--after-game", action="store_true", help="after a game over, main's event loop (its demo)")
    a = ap.parse_args()
    recipe = json.loads(a.recipe.read_text())
    hit: set[int] = set()
    generated = ROOT / "tools" / "port68k" / "out" / (a.recipe.stem + ".py")   # the closure gen.py made
    closure = set()
    if generated.exists():
        import re
        table = re.search(r"^TABLE = \{(.*)\}$", generated.read_text(), re.M)
        closure = {int(x, 16) for x in re.findall(r"(0x[0-9a-f]+): f_", table.group(1))} if table else set()
    for level in [int(x) for x in a.level.split(",")]:
        g = game.Game(a.edition, level, title=a.title)
        g.after_game = a.after_game
        g.keys_for_frame = game.parse_keys(a.keys)
        starts = {0x100000 + seg * 0x10000 + off for seg, fs in g.func_starts.items() for off, _ in fs}
        before = len(hit)
        looped = {"yes": False}

        def block(uc, addr, size, _, g=g, starts=starts, looped=looped):
            if addr == 0x130812:
                looped["yes"] = True
            if (not looped["yes"] if a.startup else g.frames >= 1) and addr in starts:
                hit.add(addr)

        g.uc.hook_add(UC_HOOK_BLOCK, block, begin=0x100000, end=0x200000)
        g.run_level(a.frames)
        print(f"level {level}: {g.frames} frames, {len(hit) - before} routines not seen before"
              + (f", {len(hit - closure)} outside the generated {generated.name}" if closure else ""), flush=True)
    have = set(recipe.get("roots", []))
    skip = set(recipe.get("not_roots", []))
    new = sorted({name(x) for x in hit} - have - skip, key=lambda s: (int(s.split(":")[0]), int(s.split(":")[1], 16)))
    recipe.setdefault("roots", []).extend(new)
    recipe.setdefault("discovered_by", []).append({"level": a.level if "," in a.level else int(a.level), "frames": a.frames, "keys": a.keys,
                                                   "startup": a.startup, "added": len(new)})
    a.recipe.write_text(json.dumps(recipe, indent=1) + "\n")
    print(f"{len(hit)} routines ran; {len(new)} added -> {a.recipe}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
