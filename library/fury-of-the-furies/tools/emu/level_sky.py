#!/usr/bin/env python3
"""Run the game's own sky builder (CODE 5:0x69c, `build_level_sky`) for each level, 8-bit mode.

    nix-shell --run 'python3 tools/emu/level_sky.py mac-1.1'          # every level with a QMAP
    nix-shell --run 'python3 tools/emu/level_sky.py mac-1.1 0 12'     # some levels

Output: sources/extracted/<edition>/sky/<level>.json: the 832-byte per-row colour table
(A5-0x4628) and the level palette as the routine leaves it (pltt 1000 + s with its entries
0xC0..0xFE replaced by the sky gradient), i.e. what render_level_bitmap (10:0x394) and the screen
use. The reference for a port of build_level_sky.

Set-up, as setup_level (3:0x141a) leaves the world before calling it: g_screen_depth (A5-0x51aa)
= 8, g_level_number (A5-0x544a) = the level (= its QMAP id: setup_level calls
load_level_map(g_level_number)), the colour tables A5-0x464e (0x900 bytes) and A5-0x464a
(0x800) as 5:0x198 allocates them, the level palette as load_level_palette (5:0x4) loads it:
`pltt` 1000 + the map's graphics set. Traps: _GetPalette returns that palette's handle;
_BlockMove copies; _SetEntries and _ActivatePalette are recorded only (they act on the screen).
"""

from __future__ import annotations

import json
import struct
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from mac68k import ROOT, Mac68k, set_d0  # noqa: E402
from unicorn.m68k_const import UC_M68K_REG_A0, UC_M68K_REG_A1, UC_M68K_REG_D0, UC_M68K_REG_A7  # noqa: E402

SEG, ENTRY = 5, 0x69c
LEVEL, DEPTH, SKY, CT16, CT256, WINDOW_PALETTE = -0x544a, -0x51aa, -0x4628, -0x464e, -0x464a, -0x5db8
SKY_ROWS = 0x340


def run(edition: str, level: int) -> dict:
    ex = ROOT / "sources" / "extracted" / edition
    qmap = (ex / "unpacked" / "QMAP" / f"{level}.bin").read_bytes()
    gset = struct.unpack_from(">H", qmap, 0x1F18)[0]
    pltt = (ex / "datafork" / "pltt" / f"{1000 + gset}.bin").read_bytes()
    m = Mac68k(edition)
    m.uc.mem_write(m.a5(LEVEL), struct.pack(">h", level))
    m.uc.mem_write(m.a5(DEPTH), struct.pack(">h", 8))
    m.write_u32(m.a5(CT16), m.new_ptr(0x900))
    m.write_u32(m.a5(CT256), m.new_ptr(0x800))
    m.uc.mem_write(m.a5(SKY), bytes(SKY_ROWS))
    palette = m.new_handle(len(pltt))
    m.uc.mem_write(m.read_u32(palette), pltt)
    m.write_u32(m.a5(WINDOW_PALETTE), palette)
    log = []

    def get_palette(uc):                       # FUNCTION GetPalette(w: WindowPtr): PaletteHandle
        (w,) = m.pascal_args(uc, [4])
        m.write_u32(uc.reg_read(UC_M68K_REG_A7), palette)

    def block_move(uc):                        # A0 source, A1 destination, D0 count
        n = uc.reg_read(UC_M68K_REG_D0)
        uc.mem_write(uc.reg_read(UC_M68K_REG_A1), bytes(uc.mem_read(uc.reg_read(UC_M68K_REG_A0), n)))
        set_d0(uc, 0)

    def set_entries(uc):                       # PROCEDURE SetEntries(start, count: INTEGER; aTable)
        start, count, table = m.pascal_args(uc, [2, 2, 4])
        log.append(("SetEntries", start, count))

    def activate_palette(uc):                  # PROCEDURE ActivatePalette(w: WindowPtr)
        m.pascal_args(uc, [4])
        log.append(("ActivatePalette",))

    m.trap_word(0xAA96, get_palette)
    m.trap_word(0xA02E, block_move)
    m.trap_word(0xAA3F, set_entries)
    m.trap_word(0xAA94, activate_palette)
    m.call(SEG, ENTRY, [])
    sky = bytes(m.uc.mem_read(m.a5(SKY), SKY_ROWS))
    pal = bytes(m.uc.mem_read(m.read_u32(palette), len(pltt)))
    n = struct.unpack_from(">H", pal, 0)[0]
    rgb = [[c >> 8 for c in struct.unpack_from(">HHH", pal, 16 + 16 * k)] for k in range(n)]
    return {"level": level, "graphics_set": gset, "pltt": 1000 + gset, "sky_rows": list(sky),
            "palette_rgb8": rgb, "palette_changed": [k for k in range(n) if pal[16 + 16 * k:22 + 16 * k] != pltt[16 + 16 * k:22 + 16 * k]],
            "traps": log}


def main() -> int:
    if len(sys.argv) < 2:
        print(__doc__)
        return 2
    edition = sys.argv[1]
    ex = ROOT / "sources" / "extracted" / edition
    levels = [int(x) for x in sys.argv[2:]] or sorted(int(p.stem) for p in (ex / "unpacked" / "QMAP").glob("*.bin"))
    out = ex / "sky"
    out.mkdir(parents=True, exist_ok=True)
    failed = 0
    for lv in levels:
        try:
            r = run(edition, lv)
        except (RuntimeError, MemoryError) as e:
            failed += 1
            print(f"level {lv}: FAILED {e}")
            continue
        (out / f"{lv}.json").write_text(json.dumps(r) + "\n")
        rows = r["sky_rows"]
        print(f"level {lv}: set {r['graphics_set']}, sky indices {min(rows)}..{max(rows)}, "
              f"{len(r['palette_changed'])} palette entries changed, traps {[t[0] for t in r['traps']]}")
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
