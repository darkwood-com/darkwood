#!/usr/bin/env python3
"""CODE resources -> immutable Ghidra C exports (the reconstruction pipeline's first stage).

    python3 tools/ghidra/export_code.py --edition mac-1.1          # every CODE segment
    python3 tools/ghidra/export_code.py --edition mac-1.1 --segment 3
    python3 tools/ghidra/export_code.py --extracted <dir> --out <dir>   # any extract.py tree

Reads the CODE resources tools/extract.py wrote (sources/extracted/<edition>/CODE/<id>.bin) and,
for each segment n > 0, runs Ghidra's headless analyzer (GHIDRA_INSTALL_DIR, default
/Applications/Ghidra) on the segment as Hellcats did its own: raw binary at base 0, in the
68000:BE:32:MacAline language when tools/ghidra/install_language.py has installed it (A-line traps
decoded as calls to functions named after the traps, MacTraps.java), else Ghidra's stock 68000
(where every trap stops analysis, as in Hellcats' exports), so FUN_ names are offsets in the CODE resource, the same convention as Hellcats'
ID0n.c. Before analysis a function is created at every jump-table entry CODE 0 gives the segment
(SeedEntries.java); after it, every function in the segment is decompiled (ExportCodeC.java) into

    sources/CODE/<edition>/CODE_<n>.c                 the export (never edited afterwards)
    sources/CODE/<edition>/CODE_<n>.functions.json    entries, sizes, decompile status
    sources/CODE/<edition>/segments.json              segment headers and seeds, all segments

The Ghidra project itself is temporary. A far-model segment (header 0xFFFF) is seeded at its code
start only and flagged: its jump-table layout is not decoded yet. Needs Ghidra's native decompiler
for the host (macOS ARM: support/gradle/gradlew buildNatives, as the Hellcats README says).
"""

from __future__ import annotations

import argparse
import json
import os
import struct
import subprocess
import sys
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
GHIDRA = Path(os.environ.get("GHIDRA_INSTALL_DIR", "/Applications/Ghidra"))
SCRIPTS = Path(__file__).resolve().parent
TRAPS = SCRIPTS / "mac_traps.json"
sys.path.insert(0, str(SCRIPTS))
import install_language  # noqa: E402


def jump_table(code0: bytes) -> list[dict]:
    """CODE 0: above-A5 size, below-A5 size, table size, table A5 offset, then 8-byte entries
    (offset in segment, MOVE.W #seg,-(SP), _LoadSeg)."""
    size = struct.unpack_from(">I", code0, 8)[0]
    out = []
    for i in range(size // 8):
        o = 16 + 8 * i
        off, move, seg, trap = struct.unpack_from(">HHHH", code0, o)
        if move == 0x3F3C and trap == 0xA9F0:
            out.append({"index": i, "segment": seg, "offset_in_code": off, "resource_offset": off + 4})
    return out


def segment_header(b: bytes) -> dict:
    first, count = struct.unpack_from(">HH", b, 0)
    if first == 0xFFFF:
        return {"model": "far", "code_start": 0x28}
    return {"model": "near", "first_jump_table_offset": first, "jump_table_entries": count, "code_start": 4}


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--edition")
    ap.add_argument("--extracted", type=Path)
    ap.add_argument("--out", type=Path)
    ap.add_argument("--segment", type=int, action="append")
    ap.add_argument("--plain", action="store_true", help="stock 68000 language, A-line traps not decoded")
    args = ap.parse_args()
    if not (args.edition or (args.extracted and args.out)):
        ap.error("--edition, or both --extracted and --out")
    src = args.extracted or ROOT / "sources" / "extracted" / args.edition
    out = args.out or ROOT / "sources" / "CODE" / args.edition
    code_dir = src / "CODE"
    if not (code_dir / "0.bin").exists():
        print(f"no CODE 0 under {code_dir}: run tools/extract.py first", file=sys.stderr)
        return 1
    analyzer = GHIDRA / "support" / "analyzeHeadless"
    if not analyzer.exists():
        print(f"Ghidra not found at {GHIDRA} (set GHIDRA_INSTALL_DIR)", file=sys.stderr)
        return 1
    mac = (install_language.target() / "data" / "languages" / "68040mac.ldefs").exists() and not args.plain
    language = install_language.LANG_ID if mac else "68000:BE:32:default"
    if not mac and not args.plain:
        print("68000:BE:32:MacAline is not installed (tools/ghidra/install_language.py): A-line traps will "
              "stop analysis; exporting with the stock 68000 language", file=sys.stderr)
    entries = jump_table((code_dir / "0.bin").read_bytes())
    ids = sorted(int(p.stem) for p in code_dir.glob("*.bin") if int(p.stem) > 0)
    if args.segment:
        ids = [i for i in ids if i in args.segment]
    out.mkdir(parents=True, exist_ok=True)
    seg_path = out / "segments.json"
    segments = json.loads(seg_path.read_text()) if seg_path.exists() else {}
    failed = 0
    for sid in ids:
        payload = code_dir / f"{sid}.bin"
        data = payload.read_bytes()
        header = segment_header(data)
        seeds = sorted({e["resource_offset"] for e in entries if e["segment"] == sid} | {header["code_start"]})
        c_path, idx_path = out / f"CODE_{sid}.c", out / f"CODE_{sid}.functions.json"
        for stale in (c_path, idx_path):
            stale.unlink(missing_ok=True)
        with tempfile.TemporaryDirectory() as tmp:
            seed_file = Path(tmp) / "seeds.txt"
            seed_file.write_text("".join("0x%x\n" % s for s in seeds))
            cmd = [str(analyzer), tmp, f"CODE{sid}", "-import", str(payload),
                   "-processor", "68000:BE:32:default", "-loader", "BinaryLoader", "-loader-baseAddr", "0x0",
                   "-scriptPath", str(SCRIPTS)] + (["-preScript", "MacTraps.java", str(TRAPS)] if mac else []) + [
                   "-preScript", "SeedEntries.java", str(seed_file),
                   "-postScript", "ExportCodeC.java", str(c_path), str(idx_path), "0x%x" % len(data),
                   "0x%x" % header["code_start"], f"CODE {sid} ({src.name})"]
            log = subprocess.run(cmd, capture_output=True, text=True)
        index = json.loads(idx_path.read_text()) if idx_path.exists() else []
        done = sum(1 for f in index if f["decompiled"])
        script_error = "SCRIPT ERROR" in log.stdout + log.stderr
        ok = log.returncode == 0 and index and done == len(index) and not script_error
        failed += not ok
        segments[str(sid)] = {**header, "size": len(data), "language": language, "seeds": ["0x%x" % s for s in seeds],
                              "functions": len(index), "decompiled": done}
        print(f"CODE {sid}: {len(data)} B, {header['model']}, {len(seeds)} seeds, "
              f"{len(index)} functions, {done} decompiled" + ("" if ok else "  <-- FAILED"))
        if not ok:
            for line in (log.stdout + log.stderr).splitlines():
                if "ERROR" in line or "Exception" in line or "Caused by" in line:
                    print("   ", line.strip())
    seg_path.write_text(json.dumps(dict(sorted(segments.items(), key=lambda kv: int(kv[0]))), indent=2) + "\n")
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
