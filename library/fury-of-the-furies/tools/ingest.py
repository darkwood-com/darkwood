#!/usr/bin/env python3
"""Original archives -> hash manifest -> unpacked Macintosh files with both forks, inventoried.

    nix-shell --run 'python3 tools/ingest.py'                       # sources/originals/*
    nix-shell --run 'python3 tools/ingest.py --originals <dir> --out <dir>'   # anywhere else

1. Every file in sources/originals/ is hashed (SHA-1, SHA-256) and checked against the
   checksums its provenance published (KNOWN below). The result is sources/manifest.json.
   The originals are only read.
2. Each archive is unpacked with `unar` (shell.nix) into sources/unpacked/<archive>/, keeping
   resource forks as macOS native forks (`-forks fork`). Archives found inside (a .sit in a
   .zip, a .hqx, a MacBinary .bin) are unpacked in turn, next to themselves, in <name>.unpacked/.
   Classic disk images (.dsk, .img, .image: raw HFS or Disk Copy 4.2) are read with
   tools/mac/hfs.py into <name>.unpacked/, each fork as <file>.data / <file>.rsrc, the catalog
   (type, creator, fork hashes) in <name>.unpacked/hfs.json. Compact Pro installers split over
   several disks are joined (join_compact_pro) and unpacked in turn.
3. Every resulting file is inventoried in sources/unpacked/inventory.json: path, Finder type
   and creator, both forks' sizes and SHA-256. `tools/extract.py` then takes any one of them.

Nothing is fetched from the network. Re-running replaces sources/unpacked/ entirely.
"""

from __future__ import annotations

import argparse
import hashlib
import json
import shutil
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]

# Checksums published by where the originals came from (docs/research/SOURCES.md).
KNOWN = {
    "furyofthefurries.zip": {"sha1": "d9ae29327832e133a499719ced9cbae24895e937",
                             "provenance": "macintoshrepository.org/4057 (download id 6323): "
                                           "Version 1.0, Version 1.1 + Manual + Package scans"},
    "FuryoftheFurries_demo.sit": {"sha1": "3b163f6878b3c8e3efeb69219d00ef56b2305962",
                                  "provenance": "macintoshrepository.org/4057 (download id 48571): demo"},
    **{f"mac-fury{n}.img": {"sha1": sha1, "provenance": f"archive.org/details/mac-fury: retail floppy {n} of 3, "
                                                      "flux dump (FluxEngine, Greaseweazle), dated 1994-08-18"}
       for n, sha1 in ((1, "e6981908c581469c3f4b43788c92e6a91633c1cf"),
                       (2, "f4dccf57872698c1eb8f027d2e755eede154c232"),
                       (3, "880b105c8105c1ba9985509aa8f1fe70ee070f93"))},
}
ARCHIVES = {".zip", ".sit", ".sea", ".hqx", ".cpt", ".bin", ".lha", ".lzh", ".gz", ".tar", ".7z", ".rar"}
DISKS = {".dsk", ".img", ".image", ".hfs", ".toast", ".iso", ".cdr"}


def hashes(b: bytes) -> dict[str, str]:
    return {"sha1": hashlib.sha1(b).hexdigest(), "sha256": hashlib.sha256(b).hexdigest()}


def finder_info(path: Path) -> dict[str, str] | None:
    """Type and creator from the com.apple.FinderInfo extended attribute (macOS only)."""
    try:
        hexdump = subprocess.run(["xattr", "-px", "com.apple.FinderInfo", str(path)],
                                 capture_output=True, text=True, check=True).stdout
    except (OSError, subprocess.CalledProcessError):
        return None
    raw = bytes.fromhex("".join(hexdump.split()))
    if len(raw) < 8 or raw[:8] == b"\0" * 8:
        return None
    return {"type": raw[0:4].decode("mac_roman"), "creator": raw[4:8].decode("mac_roman")}


def rsrc_fork(path: Path) -> bytes:
    try:
        return (path / "..namedfork" / "rsrc").read_bytes()
    except OSError:
        return b""


def unar(archive: Path, dest: Path) -> bool:
    dest.mkdir(parents=True, exist_ok=True)
    r = subprocess.run(["unar", "-q", "-forks", "fork", "-no-directory", "-force-overwrite",
                        "-o", str(dest), str(archive)], capture_output=True, text=True)
    if r.returncode:
        print(f"  unar failed on {archive.name}: {(r.stdout + r.stderr).strip()[:300]}")
    return r.returncode == 0


def unpack_disk(image: Path, dest: Path) -> bool:
    data = image.read_bytes()
    # Disk Copy 4.2: an 84-byte header (name, sizes, checksums, 0x0100 at 0x52), then the volume.
    if len(data) > 84 and data[0x52:0x54] == b"\x01\x00" and data[0] < 64:
        tmp = dest.with_suffix(".volume")
        dest.mkdir(parents=True, exist_ok=True)
        tmp.write_bytes(data[84:84 + int.from_bytes(data[0x40:0x44], "big")])
        image = tmp
    # tools/mac/hfs.py is the Hellcats reader (tools/VENDORED.md): 800K-class HFS volumes whose
    # forks fit their catalog extents. A larger or fragmented volume is reported, not guessed at.
    r = subprocess.run([sys.executable, "-I", str(ROOT / "tools" / "mac" / "hfs.py"), "extract",
                        str(image), "-o", str(dest)], capture_output=True, text=True)
    if r.returncode:
        print(f"  hfs.py could not read {image.name}: {(r.stdout + r.stderr).strip()[-300:]}")
        return False
    # The catalog's type, creator and fork hashes, which the .data / .rsrc files cannot carry.
    (dest / "hfs.json").write_text(r.stdout)
    return True


def join_compact_pro(unpacked: Path) -> list[Path]:
    """Compact Pro archives split over several disks ("name.sea" on disk 1, "name.sea.#2"...):
    each segment's data fork starts with 01 <volume> 'ld', the last one's bytes 4..7 give the
    directory offset. When the directory's entries all start in volume 1 and the segments only cut
    one byte stream (CONFIRMED for Fury 1.0: one entry at offset 8, sizes adding up exactly), the
    segments' payloads, concatenated behind a volume-1 header, are a single-volume archive that
    unar reads with its own CRC checks. Written as <set>/<name>.joined.cpt next to the disks."""
    sets: dict[tuple[Path, str], dict[int, Path]] = {}
    for f in unpacked.rglob("*.data"):
        name = f.name[:-len(".data")]
        base, _, part = name.partition(".sea")
        if not name.startswith(base + ".sea") or (part and not part.startswith(".#")):
            continue
        head = f.read_bytes()[:4]
        if len(head) < 4 or head[0] != 1 or head[2:4] != b"ld":
            continue
        # The disk's container (<x>.dsk.unpacked or <x>.img) is two levels up; sets are grouped by
        # the folder holding those containers.
        container = f.parent.parent
        sets.setdefault((container.parent, base), {})[head[1]] = f
    out = []
    for (where, base), parts in sorted(sets.items()):
        vols = [parts[v] for v in sorted(parts)]
        if sorted(parts) != list(range(1, len(parts) + 1)) or len(parts) < 2:
            continue
        segs = [v.read_bytes() for v in vols]
        diroff = int.from_bytes(segs[-1][4:8], "big")
        payload = b"".join(seg[8:] for seg in segs[:-1]) + segs[-1][8:diroff]
        joined = where / f"{base}.joined.cpt"
        joined.write_bytes(bytes([1, 1]) + b"ld" + (8 + len(payload)).to_bytes(4, "big") + payload + segs[-1][diroff:])
        print(f"  joined {len(segs)} Compact Pro segments -> {joined.relative_to(unpacked)}")
        out.append(joined)
    return out


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--originals", type=Path, default=ROOT / "sources" / "originals")
    ap.add_argument("--out", type=Path, default=ROOT / "sources")
    args = ap.parse_args()
    originals = sorted(p for p in args.originals.iterdir() if p.is_file() and not p.name.startswith(".")
                       and p.name != "README.md")
    if not originals:
        print(f"no originals in {args.originals}: see sources/README.md", file=sys.stderr)
        return 1
    if shutil.which("unar") is None:
        print("unar is not on PATH: run inside nix-shell", file=sys.stderr)
        return 1

    manifest = []
    for p in originals:
        b = p.read_bytes()
        h = hashes(b)
        known = KNOWN.get(p.name)
        check = None if not known else ("match" if known["sha1"] == h["sha1"] else "MISMATCH")
        manifest.append({"file": p.name, "size": len(b), **h, "published_sha1_check": check,
                         "provenance": known["provenance"] if known else "UNKNOWN: record it in docs/research/SOURCES.md"})
        print(f"{p.name}: {len(b)} B sha256 {h['sha256'][:16]}… published SHA-1 {check}")
    (args.out / "manifest.json").write_text(json.dumps(manifest, indent=2) + "\n")

    unpacked = args.out / "unpacked"
    if unpacked.exists():
        shutil.rmtree(unpacked)
    queue = []
    for p in originals:
        if p.suffix.lower() in ARCHIVES:
            queue.append((p, unpacked / p.name))
        elif p.suffix.lower() in DISKS:
            unpack_disk(p, unpacked / p.name)
    done: set[Path] = set()
    joined_once = False
    while queue:
        archive, dest = queue.pop(0)
        done.add(archive.resolve())
        if not unar(archive, dest):
            continue
        for f in sorted(dest.rglob("*")):
            if not f.is_file() or f.resolve() in done:
                continue
            ext = f.suffix.lower()
            if ext in ARCHIVES and not (ext == ".bin" and f.stat().st_size < 128):
                queue.append((f, f.parent / (f.name + ".unpacked")))
            elif ext in DISKS:
                done.add(f.resolve())
                unpack_disk(f, f.parent / (f.name + ".unpacked"))
        if not queue and not joined_once:
            joined_once = True
            for joined in join_compact_pro(unpacked):
                if joined.resolve() not in done:
                    queue.append((joined, joined.parent / (joined.name + ".unpacked")))

    # Finder info of files read from disk images, by their HFS path ("Volume:Folder:Name").
    catalog: dict[Path, dict] = {}
    for h in unpacked.rglob("hfs.json"):
        for e in json.loads(h.read_text()):
            catalog[h.parent.joinpath(*e["path"].split(":"))] = e
    inventory = []
    for f in sorted(unpacked.rglob("*")):
        if not f.is_file() or f.suffix == ".volume" or f.name == "hfs.json":
            continue
        stem = f.with_suffix("")
        if f.suffix in (".data", ".rsrc") and stem in catalog:
            if f.suffix == ".rsrc":
                continue  # recorded with its .data twin
            e = catalog[stem]
            inventory.append({"path": str(stem.relative_to(unpacked)), "finder": {"type": e["type"], "creator": e["creator"]},
                              "data_size": e["data_size"], "data_sha256": e["data_sha256"],
                              "rsrc_size": e["rsrc_size"], "rsrc_sha256": e["rsrc_sha256"] if e["rsrc_size"] else None,
                              "forks": "hfs.py (.data / .rsrc)"})
            continue
        data, fork = f.read_bytes(), rsrc_fork(f)
        inventory.append({"path": str(f.relative_to(unpacked)), "finder": finder_info(f),
                          "data_size": len(data), "data_sha256": hashlib.sha256(data).hexdigest(),
                          "rsrc_size": len(fork), "rsrc_sha256": hashlib.sha256(fork).hexdigest() if fork else None})
    (unpacked / "inventory.json").write_text(json.dumps(inventory, indent=2, ensure_ascii=False) + "\n")
    apps = [i for i in inventory if i["finder"] and i["finder"]["type"] == "APPL"]
    print(f"{len(inventory)} files unpacked, {len(apps)} applications:")
    for a in apps:
        print(f"  {a['path']}  {a['finder']['creator']}  data {a['data_size']} rsrc {a['rsrc_size']}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
