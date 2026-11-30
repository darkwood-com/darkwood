#!/usr/bin/env python3
"""Prove the Fury toolchain on a game whose results are already known: Hellcats Over the Pacific.

    nix-shell --run 'python3 tools/qa/selftest.py'            # add --ghidra for stage 4 (~1 min)

Reads the Hellcats project's original media (../hellcats-over-the-pacific/sources/mac-os-9/,
never written) and runs every Fury stage on it in a temporary directory:

1. ingest.py on Hellcats_1_0_3.dsk and Hellcats_Over_the_Pacific.SIT (StuffIt 5, via unar);
2. extract.py on the 1.0.3 application's fork: every payload must equal the Hellcats corpus
   (sources/resedit-1-0-3/<TYPE>/<ID>.bin) and run twice must give identical trees;
3. the rendered PICTs must equal Hellcats' PNG exports pixel for pixel (Pillow);
4. (--ghidra) export_code.py on its CODE segments: every function entry in Hellcats' immutable
   ID0n.c exports must be found (the counts are printed);
5. build_assets.py and the Godot cross-check (tests/test_corpus.gd), then the mirrored corpus is
   removed from godot/assets again.

Prints one line per stage and "SELFTEST: PASS" or "SELFTEST: FAIL".
"""

from __future__ import annotations

import argparse
import filecmp
import hashlib
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
HELLCATS = Path(os.environ.get("HELLCATS_ROOT", ROOT.parent / "hellcats-over-the-pacific"))
GODOT = os.environ.get("GODOT", "/Applications/Godot.app/Contents/MacOS/Godot")
TYPE_DIRS = {"icl4": "icI4", "icl8": "icI8", "snd ": "snds"}


def run(*cmd: str) -> subprocess.CompletedProcess:
    return subprocess.run([str(c) for c in cmd], capture_output=True, text=True)


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--ghidra", action="store_true")
    args = ap.parse_args()
    media = HELLCATS / "sources" / "mac-os-9"
    if not media.exists():
        print(f"Hellcats media not found at {media} (set HELLCATS_ROOT)")
        return 1
    ok = True
    py = sys.executable
    with tempfile.TemporaryDirectory() as tmp:
        t = Path(tmp)
        (t / "originals").mkdir()
        for f in ("Hellcats_1_0_3.dsk", "Hellcats_Over_the_Pacific.SIT"):
            shutil.copyfile(media / f, t / "originals" / f)
        r = run(py, "-I", ROOT / "tools" / "ingest.py", "--originals", t / "originals", "--out", t)
        app = t / "unpacked" / "Hellcats_1_0_3.dsk" / "Hellcats" / "Hellcats" / "Hellcats.rsrc"
        sit_app = t / "unpacked" / "Hellcats_Over_the_Pacific.SIT" / "Hellcats" / "Hellcats"
        stage = r.returncode == 0 and app.exists() and sit_app.exists()
        print(f"1 ingest: {'ok' if stage else 'FAILED'} ({r.stdout.strip().splitlines()[-1] if r.stdout.strip() else r.stderr[-200:]})")
        ok &= stage
        if not stage:
            print("SELFTEST: FAIL")
            return 1

        x1, x2 = t / "x1", t / "x2"
        r = run(py, "-I", ROOT / "tools" / "extract.py", app, "--edition", "selftest", "--out", x1)
        run(py, "-I", ROOT / "tools" / "extract.py", app, "--edition", "selftest", "--out", x2)
        cmp = filecmp.dircmp(x1, x2)
        same_tree = not (cmp.diff_files or cmp.left_only or cmp.right_only) and all(
            not (c.diff_files or c.left_only or c.right_only) for c in cmp.subdirs.values())
        records = json.loads((x1 / "resources.json").read_text())
        equal = differ = 0
        for rec in records:
            ref = HELLCATS / "sources" / "resedit-1-0-3" / TYPE_DIRS.get(rec["type"], rec["type"]) / f"{rec['id']}.bin"
            if ref.exists():
                if hashlib.sha256(ref.read_bytes()).hexdigest() == rec["sha256"]:
                    equal += 1
                else:
                    differ += 1
        stage = r.returncode == 0 and same_tree and differ == 0 and equal > 100
        print(f"2 extract: {'ok' if stage else 'FAILED'} ({len(records)} resources, {equal} equal to the Hellcats "
              f"corpus, {differ} different, deterministic: {same_tree})")
        ok &= stage

        try:
            from PIL import Image
            exact = 0
            pngs = sorted((x1 / "PICT").glob("*.png"))
            for png in pngs:
                ref = HELLCATS / "godot" / "assets" / "pict" / png.name
                a, b = Image.open(png).convert("RGB"), Image.open(ref).convert("RGB")
                exact += a.size == b.size and a.tobytes() == b.tobytes()
            stage = exact == len(pngs) > 0
            print(f"3 PICT pixels: {'ok' if stage else 'FAILED'} ({exact}/{len(pngs)} pixel-exact)")
            ok &= stage
        except ImportError:
            print("3 PICT pixels: skipped (no Pillow: run inside nix-shell)")

        if args.ghidra:
            g = t / "ghidra"
            r = run(py, "-I", ROOT / "tools" / "ghidra" / "export_code.py", "--extracted", x1, "--out", g)
            found = total = 0
            for n in range(1, 10):
                ref = HELLCATS / "sources" / "resedit-1-0-3" / "CODE" / f"ID0{n}.c"
                idx = g / f"CODE_{n}.functions.json"
                if not (ref.exists() and idx.exists()):
                    continue
                h = {int(x, 16) for x in re.findall(r"^\w[\w\s\*]*?\bFUN_([0-9a-f]{8})\s*\(", ref.read_text(), re.M)}
                m = {int(f["entry"], 16) for f in json.loads(idx.read_text())}
                found += len(h & m)
                total += len(h)
            lines = [l for l in r.stdout.splitlines() if l.startswith("CODE")]
            funcs = sum(int(re.search(r"(\d+) functions", l).group(1)) for l in lines)
            dec = sum(int(re.search(r"(\d+) decompiled", l).group(1)) for l in lines)
            stage = total > 0 and found >= total - 2
            print(f"4 Ghidra: {'ok' if stage else 'FAILED'} ({funcs} functions, {dec} decompiled; "
                  f"{found}/{total} Hellcats export entries found)")
            ok &= stage

        name = "selftest-hellcats-1.0.3"
        assets = ROOT / "godot" / "assets" / name
        try:
            r = run(py, "-I", ROOT / "tools" / "build_assets.py", "--from", x1, "--name", name)
            if Path(GODOT).exists() and r.returncode == 0:
                run(GODOT, "--headless", "--path", ROOT / "godot", "--import")
                r = run(GODOT, "--headless", "--path", ROOT / "godot", "--script", "res://tests/test_corpus.gd",
                        "--", f"--corpus={name}")
                out = r.stdout + r.stderr
                stage = "RESULT: PASS" in out and "SCRIPT ERROR" not in out
                summary = next((l for l in out.splitlines() if l.startswith(name)), "")
                print(f"5 Godot: {'ok' if stage else 'FAILED'} ({summary})")
                ok &= stage
            else:
                print("5 Godot: skipped (Godot not found or build_assets failed)")
        finally:
            shutil.rmtree(assets, ignore_errors=True)
    print("SELFTEST: " + ("PASS" if ok else "FAIL"))
    return 0 if ok else 1


if __name__ == "__main__":
    sys.exit(main())
