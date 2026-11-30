#!/usr/bin/env python3
"""Upscale the levels' bitmaps for the Enhanced edition, locally, with Real-ESRGAN.

A level is one pre-rendered bitmap (render_level_bitmap, CODE 10:0x394, with the sky of
build_level_sky: docs/formats/QMAP.md), scrolled under the sprites. For each level this writes,
under godot/assets/<edition>/enhanced/levels/ (ignored by Git: derived from the game's data):

    <id>_index.png   the bitmap as colour indices (8-bit grey), as tools/formats/qmap.py --faithful
                     draws it: the Enhanced shader shows the upscaled pixel only where the game's
                     screen shows this index (not a sprite, not an animated tile)
    <id>.png         the bitmap in colour, upscaled by Real-ESRGAN (default realesrgan-x4plus-anime),
                     then each pixel brought to the nearest of the colours the level bitmap uses
                     (no dithering): sharp, flat pixel art at 4 x, in the game's own colours
                     (--no-palette: as the model gives it, WebP)
    <id>_x3.png, <id>_x2.png   the same at 3 x and 2 x (Lanczos from the 4 x, then the colours
                     again): the Enhanced edition uses the largest that fits the window whole
    <id>.json        sizes, scale, model and the palette the colours come from

Nothing leaves the machine: Real-ESRGAN runs here (shell.nix, Vulkan through MoltenVK), one
level at a time, with few CPU threads; levels already done are skipped.

    nix-shell --run 'nice -n 19 python3 -I tools/enhanced/upscale_levels.py mac-1.1 0 12 40'
    nix-shell --run 'nice -n 19 python3 -I tools/enhanced/upscale_levels.py mac-1.1 --all'
"""

from __future__ import annotations

import argparse
import json
import subprocess
import sys
import tempfile
import time
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "tools" / "formats"))
import qmap  # noqa: E402
from PIL import Image  # noqa: E402


def level(edition: str, mid: int) -> tuple[Image.Image, Image.Image, list]:
    """The level bitmap as indices (L) and in colour (RGB), as qmap.py --faithful draws it."""
    m = qmap.load(edition, mid)
    s = qmap.graphics_set(m)
    sky = json.loads((ROOT / "sources" / "extracted" / edition / "sky" / f"{mid}.json").read_text())
    pixels = (ROOT / "sources" / "extracted" / edition / "unpacked" / "QBRT" / f"{20 + s}.bin").read_bytes()
    w, h, bm = qmap.level_bitmap(m, pixels, sky["sky_rows"])
    index = Image.frombytes("L", (w, h), bytes(bm))
    pal = Image.frombytes("P", (w, h), bytes(bm))
    pal.putpalette([c for rgb in sky["palette_rgb8"] for c in rgb])
    return index, pal.convert("RGB"), sky["palette_rgb8"]


def to_palette(big: Image.Image, index: Image.Image, palette: list) -> Image.Image:
    """Each pixel brought to the nearest of the colours the level bitmap uses, without dithering."""
    used = sorted(set(index.getdata()))
    flat = [c for i in used for c in palette[i]]
    flat += flat[:3] * (256 - len(used))         # unused entries: repeats of a used colour
    pal = Image.new("P", (1, 1))
    pal.putpalette([int(v) for v in flat])
    return big.quantize(palette=pal, dither=Image.Dither.NONE)


def smaller(out: Path, mid: int, edition: str, force: bool = False) -> None:
    """<id>_x3.png and <id>_x2.png from <id>.png (4 x): Lanczos, then the level's colours."""
    src = out / f"{mid}.png"
    if not src.exists():
        return
    todo = [s for s in (3, 2) if force or not (out / f"{mid}_x{s}.png").exists()]
    if not todo:
        return
    index, _rgb, palette = level(edition, mid)
    big = Image.open(src).convert("RGB")
    for s in todo:
        small = big.resize((index.width * s, index.height * s), Image.LANCZOS)
        to_palette(small, index, palette).save(out / f"{mid}_x{s}.png", optimize=True)


def upscale(src: Path, dst: Path, model: str, scale: int) -> None:
    subprocess.run(["realesrgan-ncnn-vulkan", "-i", str(src), "-o", str(dst), "-n", model,
                    "-s", str(scale), "-j", "1:1:1"], check=True, stdout=subprocess.DEVNULL,
                   stderr=subprocess.DEVNULL)


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("edition")
    ap.add_argument("maps", type=int, nargs="*", help="QMAP ids (the level numbers)")
    ap.add_argument("--all", action="store_true", help="every level with a sky record (184)")
    ap.add_argument("--model", default="realesrgan-x4plus-anime")
    ap.add_argument("--scale", type=int, default=4)
    ap.add_argument("--quality", type=int, default=90, help="WebP quality (with --no-palette)")
    ap.add_argument("--no-palette", action="store_true", help="keep the model's colours (WebP)")
    ap.add_argument("--force", action="store_true", help="redo levels already done")
    a = ap.parse_args()
    ids = a.maps
    if a.all:
        ids = sorted(int(p.stem) for p in (ROOT / "sources" / "extracted" / a.edition / "sky").glob("*.json"))
    if not ids:
        ap.error("map ids, or --all")
    out = ROOT / "godot" / "assets" / a.edition / "enhanced" / "levels"
    out.mkdir(parents=True, exist_ok=True)
    for n, mid in enumerate(ids):
        meta = out / f"{mid}.json"
        if meta.exists() and not a.force:
            smaller(out, mid, a.edition)
            continue
        t0 = time.time()
        index, rgb, palette = level(a.edition, mid)
        index.save(out / f"{mid}_index.png")
        with tempfile.TemporaryDirectory() as tmp:
            src, dst = Path(tmp) / "in.png", Path(tmp) / "out.png"
            rgb.save(src)
            upscale(src, dst, a.model, a.scale)
            big = Image.open(dst).convert("RGB")
        if big.size != (rgb.width * a.scale, rgb.height * a.scale):
            raise RuntimeError(f"level {mid}: {big.size} from {rgb.size} x {a.scale}")
        for old in (out / f"{mid}.png", out / f"{mid}.webp"):
            old.unlink(missing_ok=True)
        if a.no_palette:
            big.save(out / f"{mid}.webp", quality=a.quality, method=4)
        else:
            to_palette(big, index, palette).save(out / f"{mid}.png", optimize=True)
            smaller(out, mid, a.edition, force=True)
        meta.write_text(json.dumps({"map": mid, "width": rgb.width, "height": rgb.height,
                                    "scale": a.scale, "model": a.model,
                                    "palette_rgb8": palette}) + "\n")
        print(f"[{n + 1}/{len(ids)}] level {mid}: {rgb.width}x{rgb.height} -> x{a.scale} "
              f"in {time.time() - t0:.0f} s", flush=True)
    return 0


if __name__ == "__main__":
    sys.exit(main())
