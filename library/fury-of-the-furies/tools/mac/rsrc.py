#!/usr/bin/env python3
"""Read a Macintosh file's forks wherever they are stored, and render what can be rendered.

A classic Mac file has a data fork and a resource fork. Depending on how it left its Mac, the
resource fork is found:

- in the file's own resource fork on macOS (`<path>/..namedfork/rsrc`, as `unar` writes it);
- in an AppleDouble file (`._name` or `name.appledouble`, magic 0x00051607);
- in a MacBinary file (`name.bin`, a 128-byte header then both forks);
- as a bare fork file (`name.rsrc`);
- as the `name.data` / `name.rsrc` pair tools/mac/hfs.py writes (pass `name`).

`load_forks()` tries them in that order and says which one it used, so the provenance of every
payload stays explicit. Nothing here writes to its input.
"""

from __future__ import annotations

import struct
from pathlib import Path
from typing import Any

import decoders as D

# Fury's resource types whose decoders already exist (the Hellcats copy keys "snd " as "snds",
# the directory spelling of that project).
DECODERS = dict(D.DECODERS)
DECODERS["snd "] = D.decode_snd


def _macbinary(data: bytes) -> tuple[bytes, bytes, dict[str, Any]] | None:
    """MacBinary I/II/III: byte 0 and 74 zero, a 1..63 byte name, the fork lengths at 83 and 87."""
    if len(data) < 128 or data[0] != 0 or data[74] != 0 or not 1 <= data[1] <= 63:
        return None
    data_len, rsrc_len = struct.unpack_from(">II", data, 83)
    data_start = 128
    rsrc_start = data_start + ((data_len + 127) // 128) * 128
    if rsrc_start + rsrc_len > len(data) + 127:
        return None
    meta = {"name": data[2:2 + data[1]].decode("mac_roman"),
            "type": data[65:69].decode("mac_roman"), "creator": data[69:73].decode("mac_roman")}
    return data[data_start:data_start + data_len], data[rsrc_start:rsrc_start + rsrc_len], meta


def load_forks(path: Path) -> dict[str, Any]:
    """The data and resource forks of `path`, with where each came from."""
    path = Path(path)
    data_twin, rsrc_twin = Path(str(path) + ".data"), Path(str(path) + ".rsrc")
    if not path.exists() and data_twin.exists():
        # tools/mac/hfs.py writes a file read from a disk image as <name>.data / <name>.rsrc.
        return {"container": "hfs-fork-pair", "data": data_twin.read_bytes(),
                "rsrc": rsrc_twin.read_bytes() if rsrc_twin.exists() else b""}
    raw = path.read_bytes()
    native = path / "..namedfork" / "rsrc"
    try:
        native_fork = native.read_bytes()
    except OSError:
        native_fork = b""
    if native_fork:
        return {"container": "macos-named-fork", "data": raw, "rsrc": native_fork}
    if len(raw) >= 26 and D.u32(raw, 0) == 0x00051607:
        fork, offset = D.extract_appledouble_resource_fork(path)
        return {"container": "appledouble", "data": b"", "rsrc": fork, "rsrc_offset": offset}
    mb = _macbinary(raw)
    if mb is not None:
        data, fork, meta = mb
        return {"container": "macbinary", "data": data, "rsrc": fork, **meta}
    if len(raw) >= 16:
        try:
            D.parse_fork(raw)
            return {"container": "bare-resource-fork", "data": b"", "rsrc": raw}
        except (D.DecodeError, struct.error, UnicodeDecodeError):
            pass
    return {"container": "data-only", "data": raw, "rsrc": b""}


def pef_summary(data: bytes) -> dict[str, Any] | None:
    """A PowerPC code fragment (PEF, 'Joy!peff'), as FAT applications keep in their data fork."""
    if len(data) < 40 or data[:8] != b"Joy!peff":
        return None
    return {"format": "PEF", "architecture": data[8:12].decode("ascii", "replace"),
            "format_version": D.u32(data, 12), "section_count": D.u16(data, 32),
            "instantiated_section_count": D.u16(data, 34)}


def cfrg_summary(b: bytes) -> list[dict[str, Any]]:
    """The 'cfrg' 0 code fragment directory (Inside Macintosh: PowerPC System Software 1-31)."""
    out = []
    count = D.u32(b, 28)
    o = 32
    for _ in range(count):
        size = D.u16(b, o + 40)
        name = b[o + 43:o + 43 + b[o + 42]].decode("mac_roman")
        out.append({"architecture": b[o:o + 4].decode("ascii", "replace"), "usage": b[o + 23],
                    "where": b[o + 24], "offset": D.u32(b, o + 28), "length": D.u32(b, o + 32),
                    "name": name})
        o += size
    return out


def render_pict(b: bytes, decoded: dict[str, Any]) -> tuple[int, int, list[tuple[int, int, int]]] | None:
    """The picture's bitmap opcodes drawn onto a white frame (same-size srcCopy only; a 1-bit bitmap
    black on white, a pixel map's indices through its own colour table). This is the drawing that
    Hellcats' compare_pict_png checks its exports with, returned instead of compared. Pictures with
    text, scaling or other modes return None: rendering them needs QuickDraw itself."""
    p = decoded["properties"]
    if p.get("text"):
        return None
    # Opcodes that draw something other than a bitmap (lines, shapes, polygons, regions, text).
    if any(0x20 <= int(e["opcode"], 16) <= 0x8F and int(e["opcode"], 16) not in (0x2C, 0x2D, 0x2E)
           for e in decoded["elements"]):
        return None
    frame = p["bounds"]
    width, height = frame["width"], frame["height"]
    if width <= 0 or height <= 0:
        return None
    canvas = [(255, 255, 255)] * (width * height)
    drew = False
    for e in decoded["elements"]:
        if "row_data_offset" not in e:
            continue
        if e["transfer_mode"] not in (0, 0x40) or e["source"]["width"] != e["destination"]["width"] \
                or e["source"]["height"] != e["destination"]["height"]:
            return None
        colours = None
        if e["pixmap"]:
            ct = e["colour_table_offset"]
            device = bool(D.u16(b, ct + 4) & 0x8000)
            colours = {}
            for k in range(e["colour_table_entries"]):
                at = ct + 8 + 8 * k
                colours[k if device else D.u16(b, at)] = tuple(D.u16(b, at + 2 + 2 * c) >> 8 for c in range(3))
        depth = e.get("pixel_size", 1)
        if depth not in (1, 2, 4, 8):
            return None
        o = e["row_data_offset"]
        packed = e["name"] in ("PackBitsRect", "PackBitsRgn") and e["row_bytes"] >= 8
        bounds, dst = e["bounds"], e["destination"]
        for y in range(e["rows"]):
            if packed:
                if e["row_bytes"] > 250:
                    count, o = D.u16(b, o), o + 2
                else:
                    count, o = b[o], o + 1
                row, _ = D._unpack_bits(b, o, e["row_bytes"])
                o += count
            else:
                row, o = b[o:o + e["row_bytes"]], o + e["row_bytes"]
            sy = bounds["top"] + y
            if not (dst["top"] <= sy < dst["bottom"] and frame["top"] <= sy < frame["bottom"]):
                continue
            for x in range(dst["left"] - bounds["left"], dst["right"] - bounds["left"]):
                fx = bounds["left"] + x - frame["left"]
                if not 0 <= fx < width:
                    continue
                bit = x * depth
                value = (row[bit // 8] >> (8 - depth - bit % 8)) & ((1 << depth) - 1)
                colour = colours.get(value, (0, 0, 0)) if colours is not None else ((0, 0, 0) if value else (255, 255, 255))
                canvas[(sy - frame["top"]) * width + fx] = colour
                drew = True
    return (width, height, canvas) if drew else None


def write_png(path: Path, width: int, height: int, pixels: list[tuple[int, int, int]]) -> None:
    """A truecolour PNG with the standard library only (zlib), so extraction needs no Pillow."""
    import zlib
    rows = b"".join(b"\x00" + bytes(c for px in pixels[y * width:(y + 1) * width] for c in px)
                    for y in range(height))

    def chunk(kind: bytes, body: bytes) -> bytes:
        return struct.pack(">I", len(body)) + kind + body + struct.pack(">I", zlib.crc32(kind + body) & 0xFFFFFFFF)

    path.write_bytes(b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", struct.pack(">IIBBBBB", width, height, 8, 2, 0, 0, 0))
                     + chunk(b"IDAT", zlib.compress(rows, 9)) + chunk(b"IEND", b""))


def decode(typ: str, rid: int, b: bytes) -> tuple[dict[str, Any], str]:
    """The copied Hellcats decoder for `typ`, or the generic unknown-payload summary."""
    try:
        if typ == "CODE":
            d = D.decode_code(b, rid)
        elif typ in ("ICON", "ICN#", "ics#", "ics4", "ics8"):
            d = D.decode_icon(b, typ)
        elif typ in ("icl4", "icl8"):
            d = D.decode_icon(b, {"icl4": "icI4", "icl8": "icI8"}[typ])
        elif typ == "cicn":
            d = D.decode_cicn(b)
        elif typ in ("DITL", "MENU"):
            d = (D.decode_ditl if typ == "DITL" else D.decode_menu)(b, rid)
        elif typ == "DREL":
            d = D.decode_drel(b)
        elif typ == "ZERO" and rid == 0:
            d = D.decode_zero0(b)
        elif typ in DECODERS:
            d = DECODERS[typ](b)
        else:
            d = D.decode_unknown(b, typ)
            return d, "UNKNOWN"
        complete = d["consumed_bytes"] + d.get("trailing_bytes", 0) == len(b)
        return d, "DECODED" if complete else "PARTIAL"
    except (D.DecodeError, UnicodeDecodeError, struct.error, IndexError, KeyError) as exc:
        d = D.decode_unknown(b, typ)
        d["decode_error"] = str(exc)
        return d, "UNKNOWN"
