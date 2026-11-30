#!/usr/bin/env python3
"""Extract every resource of one Macintosh file into a deterministic, hash-checked tree.

    python3 tools/extract.py "sources/unpacked/<archive>/Fury of the Furries" --edition mac-1.1
    python3 tools/extract.py <file> --edition <name> --out <dir>   # anywhere else (tests)

Output (default sources/extracted/<edition>/):

    forks.json            the container the forks came from, both forks' sizes and SHA-256,
                          and the PowerPC fragment (PEF) when the data fork holds one
    data_fork.bin         the data fork, when not empty
    resource_fork.bin     the resource fork, byte for byte (what the Original edition opens)
    resources.json        one record per resource: type, id, name, attributes, size, SHA-256,
                          decode status, payload path
    <TYPE>/<ID>.bin       the payload, byte for byte
    <TYPE>/<ID>.json      what the copied Hellcats decoders say about it
    <TYPE>/<ID>.png       the picture, for PICTs whose bitmaps can be drawn without QuickDraw
    datafork/…, datafork_resources.json
                          the same for a data fork that is itself a resource file

The input is only read. Running it twice gives identical files. Decode statuses:
DECODED (the decoder consumed the whole payload), PARTIAL (it stopped early), UNKNOWN (no decoder,
or the decoder rejected it): an UNKNOWN payload is still extracted exactly.
"""

from __future__ import annotations

import argparse
import hashlib
import json
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "tools" / "mac"))

import rsrc  # noqa: E402
import decoders as D  # noqa: E402


def type_dir(typ: str) -> str:
    """A file-system-safe directory for a four-character type (spaces kept as '_', '/' escaped)."""
    return "".join("_" if c == " " else "%2F" if c == "/" else c if c.isprintable() else "%%%02X" % ord(c)
                   for c in typ)


def sha(b: bytes) -> str:
    return hashlib.sha256(b).hexdigest()


def dump(path: Path, obj) -> None:
    path.write_text(json.dumps(obj, indent=2, sort_keys=True, ensure_ascii=False, default=str) + "\n",
                    encoding="utf-8")


def extract_fork(fork: bytes, out: Path) -> list[dict]:
    """Every resource of one resource file into out/<TYPE>/<ID>.{bin,json,png}; the records."""
    records = []
    for r in rsrc.D.parse_fork(fork):
        typ, rid, payload = r["type"], r["id"], r["payload"]
        d = out / type_dir(typ)
        d.mkdir(parents=True, exist_ok=True)
        (d / f"{rid}.bin").write_bytes(payload)
        decoded, status = rsrc.decode(typ, rid, payload)
        if typ == "cfrg" and rid == 0:
            try:
                decoded["fragments"] = rsrc.cfrg_summary(payload)
                status = "DECODED"
            except (IndexError, D.DecodeError):
                pass
        png = None
        if typ == "PICT" and status == "DECODED":
            try:
                drawn = rsrc.render_pict(payload, decoded)
            except (IndexError, KeyError):
                drawn = None
            if drawn:
                rsrc.write_png(d / f"{rid}.png", *drawn)
                png = f"{type_dir(typ)}/{rid}.png"
        dump(d / f"{rid}.json", {"type": typ, "id": rid, "name": r["name"], "attributes": r["attributes"],
                                 "size": r["size"], "sha256": sha(payload), "status": status,
                                 "decoded": decoded})
        records.append({"type": typ, "id": rid, "name": r["name"], "attributes": r["attributes"],
                        "size": r["size"], "sha256": sha(payload), "status": status,
                        "payload": f"{type_dir(typ)}/{rid}.bin", "png": png})
    records.sort(key=lambda r: (r["type"], r["id"]))
    return records


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("file", type=Path)
    ap.add_argument("--edition", required=True, help="e.g. mac-1.0, mac-1.1, mac-demo")
    ap.add_argument("--out", type=Path, help="default: sources/extracted/<edition>")
    args = ap.parse_args()
    out = args.out or ROOT / "sources" / "extracted" / args.edition
    forks = rsrc.load_forks(args.file)
    out.mkdir(parents=True, exist_ok=True)

    summary = {"edition": args.edition, "source": str(args.file), "container": forks["container"],
               "data_fork": {"size": len(forks["data"]), "sha256": sha(forks["data"])},
               "resource_fork": {"size": len(forks["rsrc"]), "sha256": sha(forks["rsrc"])}}
    for k in ("name", "type", "creator"):
        if k in forks:
            summary[k] = forks[k]
    pef = rsrc.pef_summary(forks["data"])
    if pef:
        summary["data_fork"]["pef"] = pef
    if forks["data"]:
        (out / "data_fork.bin").write_bytes(forks["data"])
    if forks["rsrc"]:
        (out / "resource_fork.bin").write_bytes(forks["rsrc"])

    records = extract_fork(forks["rsrc"], out) if forks["rsrc"] else []
    # A data fork that is itself a resource file (Fury keeps its game data so): extracted the
    # same way under datafork/, its records in datafork_resources.json.
    data_records = []
    if forks["data"]:
        try:
            rsrc.D.parse_fork(forks["data"])
            is_rsrc = True
        except (rsrc.D.DecodeError, IndexError, UnicodeDecodeError, ValueError):
            is_rsrc = False
        if is_rsrc:
            data_records = extract_fork(forks["data"], out / "datafork")
            for r in data_records:
                r["payload"] = "datafork/" + r["payload"]
                if r["png"]:
                    r["png"] = "datafork/" + r["png"]
            dump(out / "datafork_resources.json", data_records)
            summary["data_fork"]["resource_file"] = {
                "resource_count": len(data_records),
                "types": {t: sum(1 for r in data_records if r["type"] == t) for t in sorted({r["type"] for r in data_records})}}
    records.sort(key=lambda r: (r["type"], r["id"]))
    summary["resource_count"] = len(records)
    summary["types"] = {t: sum(1 for r in records if r["type"] == t) for t in sorted({r["type"] for r in records})}
    dump(out / "forks.json", summary)
    dump(out / "resources.json", records)
    statuses = {s: sum(1 for r in records if r["status"] == s) for s in ("DECODED", "PARTIAL", "UNKNOWN")}
    print(f"{args.edition}: {forks['container']}, data {len(forks['data'])} B, rsrc {len(forks['rsrc'])} B, "
          f"{len(records)} resources in {len(summary['types'])} types {statuses}, "
          f"{sum(1 for r in records if r['png'])} PNG" + (f", PEF {pef['architecture']}" if pef else "")
          + (f"; data fork: {len(data_records)} resources in "
             f"{len(summary['data_fork']['resource_file']['types'])} types" if data_records else ""))
    return 0


if __name__ == "__main__":
    sys.exit(main())
