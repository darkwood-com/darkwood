#!/usr/bin/env python3
"""Mirror one extracted edition into the Godot project (godot/assets/<edition>/, ignored by Git).

    python3 tools/build_assets.py mac-1.1
    python3 tools/build_assets.py --from <extract.py output dir> --name <corpus name>

Copies resource_fork.bin and data_fork.bin byte for byte, unpacked/index.json (the original
decompressor's output hashes) as q_unpack_reference.json, (the Original edition opens them with its
own Resource Manager), resources.json, forks.json, and every PNG tools/extract.py rendered (the
Native edition loads those as Godot textures). Then checks each copied fork's SHA-256 against
forks.json, so the game never runs on a fork that differs from the extraction.
"""

from __future__ import annotations

import argparse
import hashlib
import json
import shutil
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("edition", nargs="?")
    ap.add_argument("--from", dest="src", type=Path)
    ap.add_argument("--name")
    args = ap.parse_args()
    src = args.src or (ROOT / "sources" / "extracted" / args.edition if args.edition else None)
    name = args.name or args.edition
    if not src or not name or not (src / "forks.json").exists():
        ap.error("an extracted edition (tools/extract.py) is needed")
    dst = ROOT / "godot" / "assets" / name
    if dst.exists():
        shutil.rmtree(dst)
    dst.mkdir(parents=True)
    forks = json.loads((src / "forks.json").read_text())
    for f in ("resource_fork.bin", "data_fork.bin", "resources.json", "forks.json"):
        if (src / f).exists():
            shutil.copyfile(src / f, dst / f)
    # The original routines' outputs as hashes only (tools/emu/q_unpack.py), for the ports' tests.
    if (src / "unpacked" / "index.json").exists():
        shutil.copyfile(src / "unpacked" / "index.json", dst / "q_unpack_reference.json")
    # build_level_sky as run in the emulator (tools/emu/level_sky.py, each level from a zeroed
    # table) and render_level_bitmap as the Python port draws it with those rows: hashes only.
    if (src / "sky").is_dir():
        sys.path.insert(0, str(ROOT / "tools" / "formats"))
        import qmap  # noqa: E402
        import objects as level_objects  # noqa: E402
        import tiny as level_tiny  # noqa: E402
        refs = {}
        for p in sorted((src / "sky").glob("*.json"), key=lambda p: int(p.stem)):
            r = json.loads(p.read_text())
            m = (src / "unpacked" / "QMAP" / f"{r['level']}.bin").read_bytes()
            sheet = (src / "unpacked" / "QBRT" / f"{20 + r['graphics_set']}.bin").read_bytes()
            _, _, bitmap = qmap.level_bitmap(m, sheet, r["sky_rows"])
            conv = level_objects.init_level_objects(m)
            sprites = (src / "unpacked" / "QBRT" / f"{level_objects.sprite_sheet_id(m, r['level'])}.bin").read_bytes()
            with_objects = bytearray(bitmap)
            w, h = qmap.dims(m)
            for o in level_objects.objects(conv):
                if o["animations"][0]:
                    level_objects.blit(with_objects, w * 16, h * 16, sprites, o["animations"][0][0], o["x"], o["y"],
                                       level_objects.sky_rule(o["kind"], o["variant"]), r["sky_rows"])
            # the Tiny drawn at level start, and the colours _SetEntries installs (tools/formats/tiny.py)
            _, _, tiny_bm, tiny_colours, tiny_form, _ = level_tiny.render(src.name, r["level"], None)
            refs[str(r["level"])] = {
                "tiny_bitmap_sha256": hashlib.sha256(bytes(tiny_bm)).hexdigest(),
                "colours_rgb8_sha256": hashlib.sha256(bytes(c for e in tiny_colours for c in e)).hexdigest(),
                "tiny_form": tiny_form,
                "objects_bitmap_sha256": hashlib.sha256(bytes(with_objects)).hexdigest(),
                "rows_sha256": hashlib.sha256(bytes(r["sky_rows"])).hexdigest(),
                "palette_rgb8_sha256": hashlib.sha256(bytes(c for e in r["palette_rgb8"] for c in e)).hexdigest(),
                "bitmap_sha256": hashlib.sha256(bytes(bitmap)).hexdigest()}
        (dst / "level_reference.json").write_text(json.dumps(refs) + "\n")
    pngs = 0
    for png in sorted(src.glob("*/*.png")):
        (dst / png.parent.name).mkdir(exist_ok=True)
        shutil.copyfile(png, dst / png.parent.name / png.name)
        pngs += 1
    for f, key in (("resource_fork.bin", "resource_fork"), ("data_fork.bin", "data_fork")):
        if (dst / f).exists() and hashlib.sha256((dst / f).read_bytes()).hexdigest() != forks[key]["sha256"]:
            print(f"{f}: SHA-256 differs from forks.json", file=sys.stderr)
            return 1
    print(f"godot/assets/{name}: forks verified, {pngs} PNG")
    return 0


if __name__ == "__main__":
    sys.exit(main())
