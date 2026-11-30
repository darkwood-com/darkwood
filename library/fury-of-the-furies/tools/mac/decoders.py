#!/usr/bin/env python3
"""Generic classic Macintosh resource decoders, copied from Hellcats Over the Pacific.

Source: library/hellcats-over-the-pacific/tools/resedit.py at commit a0c8f998, top-level
definitions copied verbatim by name (tools/VENDORED.md). The Hellcats
project stays the reference and is never imported from: this copy keeps Fury independent.
Hellcats-specific decoders (HEL1, MDPL, DATA 0 and 128, TEXT 128, the PNG comparisons) are
left out. Fury-specific code lives in tools/mac/rsrc.py, not here.
"""

from __future__ import annotations

import hashlib
import re
import struct
from pathlib import Path
from typing import Any, Callable

DITL_TYPES = {0: "user_item", 4: "button", 5: "checkbox", 6: "radio_button",
              8: "static_text", 16: "editable_text", 32: "icon", 64: "picture"}

# Hellcats' own per-item and per-menu identities are not copied: Fury's are recorded once its
# DITL and MENU resources are read, and until then every item keeps its default identity.
DITL_ITEM_IDENTITIES: dict[tuple[int, int], str] = {}
MENU_HANDLERS: dict[tuple[int, int], tuple[str, str]] = {}

class DecodeError(ValueError):
    pass


def u16(b: bytes, o: int) -> int:
    if o + 2 > len(b):
        raise DecodeError(f"u16 at {o:#x} exceeds {len(b)} bytes")
    return struct.unpack_from(">H", b, o)[0]


def i16(b: bytes, o: int) -> int:
    if o + 2 > len(b):
        raise DecodeError(f"i16 at {o:#x} exceeds {len(b)} bytes")
    return struct.unpack_from(">h", b, o)[0]


def u32(b: bytes, o: int) -> int:
    if o + 4 > len(b):
        raise DecodeError(f"u32 at {o:#x} exceeds {len(b)} bytes")
    return struct.unpack_from(">I", b, o)[0]


def rect(b: bytes, o: int = 0) -> dict[str, int]:
    top, left, bottom, right = (i16(b, o + n) for n in (0, 2, 4, 6))
    return {
        "top": top, "left": left, "bottom": bottom, "right": right,
        "width": right - left, "height": bottom - top,
    }


def pstring(b: bytes, o: int) -> tuple[str, int, str]:
    if o >= len(b):
        raise DecodeError(f"Pascal string length at {o:#x} exceeds data")
    n = b[o]
    if o + 1 + n > len(b):
        raise DecodeError(f"Pascal string at {o:#x} is truncated")
    raw = b[o + 1:o + 1 + n]
    return raw.decode("mac_roman"), o + 1 + n, raw.hex()


def base_decode(fmt: str, size: int) -> dict[str, Any]:
    return {"format": fmt, "consumed_bytes": size, "trailing_bytes": 0,
            "properties": {}, "elements": []}


def decode_alrt(b: bytes) -> dict[str, Any]:
    if len(b) != 12:
        raise DecodeError("ALRT must be 12 bytes")
    d = base_decode("Classic Macintosh AlertTemplate", 12)
    d["properties"] = {"bounds": rect(b), "ditl_id": i16(b, 8),
                       "stage_word": f"0x{u16(b, 10):04X}",
                       "stages": [(u16(b, 10) >> s) & 15 for s in (12, 8, 4, 0)]}
    return d


def decode_dlog(b: bytes) -> dict[str, Any]:
    if len(b) < 21:
        raise DecodeError("DLOG shorter than fixed template plus title")
    title, end, raw = pstring(b, 20)
    d = base_decode("Classic Macintosh DialogTemplate", end)
    d["trailing_bytes"] = len(b) - end
    d["properties"] = {
        "bounds": rect(b), "window_procedure_id": u16(b, 8),
        "visible": bool(b[10]), "go_away_box": bool(b[12]),
        "refcon": u32(b, 14), "ditl_id": i16(b, 18), "title": title,
        "title_bytes_hex": raw,
    }
    return d


def decode_ditl(b: bytes, rid: int | None = None) -> dict[str, Any]:
    if len(b) < 2:
        raise DecodeError("DITL lacks count")
    count = u16(b, 0) + 1
    off = 2
    items = []
    incomplete = None
    for index in range(1, count + 1):
        start = off
        if off + 14 > len(b):
            incomplete = {"index": index, "offset": start, "status": "TRUNCATED",
                          "available_bytes_hex": b[start:].hex(),
                          "minimum_missing_bytes": off + 14 - len(b)}
            items.append(incomplete)
            off = len(b)
            break
        reserved = u32(b, off)
        bounds = rect(b, off + 4)
        type_byte = b[off + 12]
        data_len = b[off + 13]
        data_start = off + 14
        data_end = data_start + data_len
        if data_end > len(b):
            raise DecodeError(f"DITL item {index} data truncated")
        raw = b[data_start:data_end]
        kind_code = type_byte & 0x7F
        item: dict[str, Any] = {
            "index": index, "offset": start, "reserved_handle": reserved,
            "bounds": bounds, "type_byte": f"0x{type_byte:02X}",
            "type_code": kind_code, "item_type": DITL_TYPES.get(kind_code, "unknown"),
            "enabled": not bool(type_byte & 0x80), "data_length": data_len,
            "data_hex": raw.hex(),
        }
        if kind_code in (4, 5, 6, 8, 16):
            item["text"] = raw.decode("mac_roman")
            item["placeholders"] = re.findall(r"\^[0-9]", item["text"])
        elif kind_code in (32, 64) and data_len == 2:
            item["referenced_resource_id"] = int.from_bytes(raw, "big", signed=True)
            item["referenced_resource_type"] = "ICON" if kind_code == 32 else "PICT"
        default_identity = item.get("text") or {
            "user_item": "custom drawing region", "editable_text": "editable text field",
            "static_text": "dynamic or empty static text field", "picture": "picture item",
            "icon": "icon item",
        }.get(item["item_type"], item["item_type"].replace("_", " "))
        item["descriptive_identity"] = DITL_ITEM_IDENTITIES.get((rid, index), default_identity)
        item["alignment"] = "word_aligned"
        item["padding_bytes"] = 1 if data_end & 1 else 0
        items.append(item)
        off = data_end + (data_end & 1)
    d = base_decode("Classic Macintosh Dialog Item List", off)
    d["trailing_bytes"] = len(b) - off
    d["properties"] = {"encoded_count_minus_one": u16(b, 0), "item_count": count,
                       "decoded_item_count": count if incomplete is None else count - 1,
                       "parse_complete": incomplete is None,
                       "structure_status": "verified" if incomplete is None else "partial_truncated"}
    d["elements"] = items
    return d


def decode_cntl(b: bytes) -> dict[str, Any]:
    if len(b) < 23:
        raise DecodeError("CNTL is shorter than template")
    title, end, raw = pstring(b, 22)
    d = base_decode("Classic Macintosh ControlTemplate", end)
    d["trailing_bytes"] = len(b) - end
    d["properties"] = {
        "bounds": rect(b), "initial_value": i16(b, 8), "visible": bool(b[10]),
        "fill_byte": b[11], "maximum": i16(b, 12), "minimum": i16(b, 14),
        "procedure_id": i16(b, 16), "refcon": u32(b, 18), "title": title,
        "title_bytes_hex": raw,
    }
    return d


def decode_menu(b: bytes, rid: int | None = None) -> dict[str, Any]:
    if len(b) < 15:
        raise DecodeError("MENU shorter than header")
    title, off, title_raw = pstring(b, 14)
    items = []
    index = 1
    while off < len(b):
        if b[off] == 0:
            off += 1
            break
        text, end, raw = pstring(b, off)
        if end + 4 > len(b):
            raise DecodeError(f"MENU item {index} attributes truncated")
        icon, key, mark, style = b[end:end + 4]
        items.append({"index": index, "text": text, "text_bytes_hex": raw,
                      "separator": text == "-", "icon_number": icon,
                      "keyboard_equivalent": chr(key) if 32 <= key < 127 else None,
                      "keyboard_byte": key, "mark_or_submenu": mark, "style": style})
        index += 1
        off = end + 4
    flags = u32(b, 10)
    for item in items:
        item["enabled"] = bool(flags & (1 << item["index"]))
        if item["separator"]:
            item["command_handler"] = "no action (separator)"
            item["command_handler_status"] = "VERIFIED"
        elif rid == 3:
            item["command_handler"] = f"SystemEdit({item['index'] - 1}); SysBeep(5) if unhandled"
            item["command_handler_status"] = "VERIFIED"
        elif (rid, item["index"]) in MENU_HANDLERS:
            handler, status = MENU_HANDLERS[(rid, item["index"])]
            item["command_handler"] = handler
            item["command_handler_status"] = status
        else:
            item["command_handler"] = None
            item["command_handler_status"] = "UNKNOWN"
    d = base_decode("Classic Macintosh Menu Resource", off)
    d["trailing_bytes"] = len(b) - off
    d["properties"] = {"menu_id": i16(b, 0), "width": i16(b, 2),
                       "height": i16(b, 4), "menu_definition_proc": u32(b, 6),
                       "enable_flags": f"0x{flags:08X}", "title": title,
                       "title_bytes_hex": title_raw, "item_count": len(items)}
    d["elements"] = items
    return d


def decode_strlist(b: bytes) -> dict[str, Any]:
    count = u16(b, 0)
    off = 2
    strings = []
    for index in range(1, count + 1):
        text, off, raw = pstring(b, off)
        strings.append({"index": index, "text": text, "bytes_hex": raw,
                        "placeholders": re.findall(r"\^[0-9]|%[a-zA-Z]", text)})
    d = base_decode("Classic Macintosh String List", off)
    d["trailing_bytes"] = len(b) - off
    d["properties"] = {"string_count": count, "encoding": "mac_roman"}
    d["elements"] = strings
    return d


def decode_text(b: bytes) -> dict[str, Any]:
    text = b.decode("mac_roman")
    d = base_decode("MacRoman Text Resource", len(b))
    d["properties"] = {"text": text, "encoding": "mac_roman",
                       "line_ending": "CR" if "\r" in text and "\n" not in text else "none_or_mixed",
                       "line_count": text.count("\r") + 1}
    return d


def decode_styl(b: bytes) -> dict[str, Any]:
    count = u16(b, 0)
    expected = 2 + count * 20
    if len(b) < expected:
        raise DecodeError("styl records truncated")
    runs = []
    faces = [(1, "bold"), (2, "italic"), (4, "underline"), (8, "outline"),
             (16, "shadow"), (32, "condense"), (64, "extend")]
    for i in range(count):
        o = 2 + i * 20
        face = b[o + 10]
        runs.append({"index": i + 1, "start_character": u32(b, o),
                     "line_height": u16(b, o + 4), "font_ascent": u16(b, o + 6),
                     "font_id": u16(b, o + 8), "face_bits": f"0x{face:02X}",
                     "faces": [name for bit, name in faces if face & bit],
                     "font_size": u16(b, o + 12),
                     "rgb16": [u16(b, o + 14), u16(b, o + 16), u16(b, o + 18)]})
    d = base_decode("Classic Macintosh TextStyle Resource", expected)
    d["trailing_bytes"] = len(b) - expected
    d["properties"] = {"style_run_count": count}
    d["elements"] = runs
    return d


def decode_vers(b: bytes) -> dict[str, Any]:
    if len(b) < 8:
        raise DecodeError("vers header truncated")
    short, off, short_raw = pstring(b, 6)
    long, end, long_raw = pstring(b, off)
    major = b[0]
    minor_bug = b[1]
    stages = {0x20: "development", 0x40: "alpha", 0x60: "beta", 0x80: "final"}
    d = base_decode("Classic Macintosh Version Resource", end)
    d["trailing_bytes"] = len(b) - end
    d["properties"] = {
        "major": major, "minor": minor_bug >> 4, "bugfix": minor_bug & 15,
        "version": f"{major}.{minor_bug >> 4}.{minor_bug & 15}",
        "stage_code": f"0x{b[2]:02X}", "stage": stages.get(b[2], "unknown"),
        "non_release_revision": b[3], "region_code": u16(b, 4),
        "short_string": short, "long_string": long,
        "short_bytes_hex": short_raw, "long_bytes_hex": long_raw,
    }
    return d


def decode_size(b: bytes) -> dict[str, Any]:
    if len(b) != 10:
        raise DecodeError("SIZE must be 10 bytes")
    flags = u16(b, 0)
    names = {0x8000: "save_screen", 0x4000: "accept_suspend_resume_events",
             0x2000: "disable_option", 0x1000: "can_background",
             0x0800: "multi_finder_aware", 0x0400: "background_only",
             0x0200: "dont_get_front_click", 0x0100: "ignore_child_died_events",
             0x0080: "is_32_bit_compatible", 0x0040: "high_level_event_aware",
             0x0020: "local_and_remote_high_level_events", 0x0010: "stationery_aware",
             0x0008: "use_text_edit_services", 0x0004: "reserved_0x0004",
             0x0002: "reserved_0x0002", 0x0001: "reserved_0x0001"}
    d = base_decode("Classic Macintosh SIZE Resource", 10)
    d["properties"] = {"flags_word": f"0x{flags:04X}",
                       "set_flags": [v for k, v in names.items() if flags & k],
                       "preferred_memory_bytes": u32(b, 2), "minimum_memory_bytes": u32(b, 6)}
    return d


def decode_fref(b: bytes) -> dict[str, Any]:
    if len(b) < 7:
        raise DecodeError("FREF shorter than seven bytes")
    name, end, raw = pstring(b, 6)
    d = base_decode("Classic Macintosh File Reference", end)
    d["trailing_bytes"] = len(b) - end
    d["properties"] = {"file_type": b[:4].decode("mac_roman"),
                       "local_icon_id": i16(b, 4), "filename": name,
                       "filename_bytes_hex": raw}
    return d


def decode_bndl(b: bytes) -> dict[str, Any]:
    if len(b) < 8:
        raise DecodeError("BNDL header truncated")
    count = u16(b, 6) + 1
    off = 8
    groups = []
    for gi in range(count):
        if off + 6 > len(b):
            raise DecodeError(f"BNDL group {gi + 1} truncated")
        typ = b[off:off + 4].decode("mac_roman")
        n = u16(b, off + 4) + 1
        off += 6
        mappings = []
        for _ in range(n):
            mappings.append({"local_id": i16(b, off), "resource_id": i16(b, off + 2)})
            off += 4
        groups.append({"resource_type": typ, "mapping_count": n, "mappings": mappings})
    d = base_decode("Classic Macintosh Bundle Resource", off)
    d["trailing_bytes"] = len(b) - off
    d["properties"] = {"creator_code": b[:4].decode("mac_roman"),
                       "bundle_version": u16(b, 4), "mapping_group_count": count}
    d["elements"] = groups
    return d


def decode_clut(b: bytes) -> dict[str, Any]:
    if len(b) < 8:
        raise DecodeError("clut header truncated")
    count = u16(b, 6) + 1
    expected = 8 + 8 * count
    if len(b) < expected:
        raise DecodeError("clut color entries truncated")
    colors = []
    for i in range(count):
        o = 8 + 8 * i
        rgb16 = [u16(b, o + 2), u16(b, o + 4), u16(b, o + 6)]
        rgb8 = [round(v * 255 / 65535) for v in rgb16]
        colors.append({"entry": i, "value": u16(b, o), "rgb16": rgb16,
                       "rgb8": rgb8, "hex_rgb8": "#" + "".join(f"{v:02X}" for v in rgb8)})
    d = base_decode("Macintosh ColorTable", expected)
    d["trailing_bytes"] = len(b) - expected
    d["properties"] = {"seed": u32(b, 0), "flags": f"0x{u16(b, 4):04X}",
                       "encoded_size_minus_one": u16(b, 6), "color_count": count}
    d["elements"] = colors
    return d


def decode_icon(b: bytes, typ: str) -> dict[str, Any]:
    specs = {"ICON": (32, 32, 1, False), "ICN#": (32, 32, 1, True),
             "icI4": (32, 32, 4, False), "icI8": (32, 32, 8, False),
             "ics#": (16, 16, 1, True), "ics4": (16, 16, 4, False),
             "ics8": (16, 16, 8, False)}
    w, h, depth, has_mask = specs[typ]
    expected = w * h * depth // 8 * (2 if has_mask else 1)
    if len(b) != expected:
        raise DecodeError(f"{typ} expected {expected} bytes, got {len(b)}")
    d = base_decode("Classic Macintosh Icon Bitmap", len(b))
    d["properties"] = {"width": w, "height": h, "depth_bits": depth,
                       "has_embedded_mask": has_mask,
                       "pixel_data_bytes": w * h * depth // 8,
                       "mask_data_bytes": w * h // 8 if has_mask else 0,
                       "palette_reference": None}
    return d


def decode_cicn(b: bytes) -> dict[str, Any]:
    """Decode the serialized CIcon container and all embedded palette entries."""
    if len(b) < 90:
        raise DecodeError("cicn shorter than CIcon header and color table")
    pixel_row_bytes = u16(b, 4) & 0x3FFF
    bounds = rect(b, 6)
    depth = u16(b, 32)
    mask_row_bytes = u16(b, 54) & 0x3FFF
    mask_bounds = rect(b, 56)
    bitmap_row_bytes = u16(b, 68) & 0x3FFF
    bitmap_bounds = rect(b, 70)
    mask_size = mask_row_bytes * mask_bounds["height"]
    bitmap_size = bitmap_row_bytes * bitmap_bounds["height"]
    mask_offset = 82
    bitmap_offset = mask_offset + mask_size
    color_table_offset = bitmap_offset + bitmap_size
    if color_table_offset + 8 > len(b):
        raise DecodeError("cicn mask/bitmap data exceeds payload")
    color_count = u16(b, color_table_offset + 6) + 1
    color_table_size = 8 + color_count * 8
    pixel_offset = color_table_offset + color_table_size
    pixel_size = pixel_row_bytes * bounds["height"]
    end = pixel_offset + pixel_size
    if end > len(b):
        raise DecodeError("cicn indexed pixel data is truncated")
    colors = []
    for i in range(color_count):
        o = color_table_offset + 8 + i * 8
        rgb16 = [u16(b, o + 2), u16(b, o + 4), u16(b, o + 6)]
        rgb8 = [round(v * 255 / 65535) for v in rgb16]
        colors.append({"kind": "palette_entry", "entry": i, "value": u16(b, o),
                       "rgb16": rgb16, "rgb8": rgb8,
                       "hex_rgb8": "#" + "".join(f"{v:02X}" for v in rgb8)})
    d = base_decode("Classic Macintosh Color Icon", end)
    d["trailing_bytes"] = len(b) - end
    d["properties"] = {
        "bounds": bounds, "width": bounds["width"], "height": bounds["height"],
        "depth_bits": depth, "pixel_row_bytes": pixel_row_bytes,
        "component_count": u16(b, 34), "component_size_bits": u16(b, 36),
        "pack_type": u16(b, 16), "pack_size": u32(b, 18),
        "horizontal_resolution_fixed": f"0x{u32(b, 22):08X}",
        "vertical_resolution_fixed": f"0x{u32(b, 26):08X}",
        "mask_bounds": mask_bounds, "mask_row_bytes": mask_row_bytes,
        "bitmap_bounds": bitmap_bounds, "bitmap_row_bytes": bitmap_row_bytes,
        "mask_data_offset": mask_offset, "mask_data_bytes": mask_size,
        "monochrome_bitmap_offset": bitmap_offset, "monochrome_bitmap_bytes": bitmap_size,
        "color_table_offset": color_table_offset, "color_table_seed": u32(b, color_table_offset),
        "color_table_flags": f"0x{u16(b, color_table_offset + 4):04X}",
        "color_count": color_count, "indexed_pixel_data_offset": pixel_offset,
        "indexed_pixel_data_bytes": pixel_size,
    }
    d["elements"] = colors
    return d


def clut8() -> list[tuple[int, int, int]]:
    """The System's default 8-bit table: the 6 x 6 x 6 cube from white without black (0..214), the
    ten-step red, green, blue and grey ramps (215..254), black (255)."""
    levels = (0xFF, 0xCC, 0x99, 0x66, 0x33, 0x00)
    out = [(r, g, b) for r in levels for g in levels for b in levels][:215]
    ramp = (0xEE, 0xDD, 0xBB, 0xAA, 0x88, 0x77, 0x55, 0x44, 0x22, 0x11)
    out += [(v, 0, 0) for v in ramp] + [(0, v, 0) for v in ramp] + [(0, 0, v) for v in ramp] + [(v, v, v) for v in ramp]
    return out + [(0, 0, 0)]


def decode_drel(b: bytes) -> dict[str, Any]:
    if len(b) % 2:
        raise DecodeError("DREL length is not word-aligned")
    offsets = [u16(b, o) for o in range(0, len(b), 2)]
    d = base_decode("Hellcats A5 World Relocation Offset Table", len(b))
    d["properties"] = {"entry_count": len(offsets), "entry_width_bytes": 2,
                       "byte_order": "big_endian", "minimum_offset": min(offsets),
                       "maximum_offset": max(offsets)}
    d["elements"] = [{"index": i + 1, "a5_world_offset": value} for i, value in enumerate(offsets)]
    return d


def decode_zero0(b: bytes) -> dict[str, Any]:
    """ZERO 0: one word per zero word of DATA 0, the count of further zero bytes after it (CODE 1
    0x34, the C runtime's start-up: MOVE.W (A2)+,D1, then D1 times CLR.B (A1)+ by DBF)."""
    d = decode_word_stream(b, "Hellcats A5 World Zero-Run Initialization Word Stream")
    d["properties"].update({"field_semantics": "verified", "zero_byte_total": sum(e["u16_be"] for e in d["elements"]),
                            "meaning": "zero bytes following each zero word of DATA 0, in order",
                            "consumer": "CODE 1 0x34 (C runtime start-up)"})
    return d




PICT_FIXED = {0x00: 0, 0x02: 8, 0x03: 2, 0x04: 1, 0x05: 2, 0x06: 4, 0x07: 4, 0x08: 2, 0x09: 8, 0x0A: 8,
              0x0B: 4, 0x0C: 4, 0x0D: 2, 0x0E: 4, 0x0F: 4, 0x10: 8, 0x15: 2, 0x16: 2, 0x1A: 6, 0x1B: 6,
              0x1C: 0, 0x1D: 6, 0x1E: 0, 0x1F: 6, 0x20: 8, 0x21: 4, 0x22: 6, 0x23: 2, 0xA0: 2}


PICT_NAMES = {0x00: "NOP", 0x01: "Clip", 0x02: "BkPat", 0x03: "TxFont", 0x04: "TxFace", 0x05: "TxMode",
              0x06: "SpExtra", 0x07: "PnSize", 0x08: "PnMode", 0x09: "PnPat", 0x0A: "FillPat", 0x0B: "OvSize",
              0x0C: "Origin", 0x0D: "TxSize", 0x0E: "FgColor", 0x0F: "BkColor", 0x10: "TxRatio",
              0x11: "Version", 0x1E: "DefHilite", 0x28: "LongText", 0x29: "DHText", 0x2A: "DVText",
              0x2B: "DHDVText", 0x2C: "FontName", 0x2E: "GlyphState", 0x31: "paintRect", 0x90: "BitsRect",
              0x91: "BitsRgn", 0x98: "PackBitsRect", 0x99: "PackBitsRgn", 0xA0: "ShortComment",
              0xA1: "LongComment", 0xFF: "OpEndPic", 0x0C00: "HeaderOp"}


def _pict_pixels(b: bytes, o: int, v2: bool, packed: bool, rgn: bool) -> tuple[int, dict[str, Any]]:
    """(Pack)BitsRect / Rgn: a bitmap (or, in version 2 with rowBytes bit 15, a pixel map and its
    colour table), source and destination rects, mode, the mask region, then the rows (PackBits
    rows carry a byte count, a word one past 250 row bytes; under 8 row bytes rows are unpacked)."""
    rb = u16(b, o)
    pixmap = bool(v2 and rb & 0x8000)
    row_bytes = rb & 0x3FFF
    bounds = rect(b, o + 2)
    rows = struct.unpack(">h", b[o + 6:o + 8])[0] - struct.unpack(">h", b[o + 2:o + 4])[0]
    o += 10
    info: dict[str, Any] = {"pixmap": pixmap, "row_bytes": row_bytes, "bounds": bounds, "rows": rows}
    if pixmap:
        info["pixel_size"] = u16(b, o + 18)
        o += 36
        info["colour_table_entries"] = u16(b, o + 6) + 1
        info["colour_table_offset"] = o
        o += 8 + 8 * info["colour_table_entries"]
    info["source"] = rect(b, o)
    info["destination"] = rect(b, o + 8)
    info["transfer_mode"] = u16(b, o + 16)
    o += 18
    if rgn:
        o += u16(b, o)
    info["row_data_offset"] = o
    if not packed or row_bytes < 8:
        o += rows * row_bytes
    else:
        for _ in range(rows):
            o += (2 + u16(b, o)) if row_bytes > 250 else (1 + b[o])
    return o, info


def decode_pict(b: bytes) -> dict[str, Any]:
    """A QuickDraw picture: size word, frame, then its opcode stream walked to OpEndPic (Inside
    Macintosh: Imaging With QuickDraw, appendix A): version 1 one-byte opcodes, version 2 word
    opcodes on word boundaries. Each opcode is an element with its offset and data length (pixel
    opcodes with their bitmap's layout); the text the text opcodes draw is collected."""
    if len(b) < 10:
        raise DecodeError("PICT header truncated")
    v2 = len(b) >= 14 and u16(b, 10) == 0x0011 and u16(b, 12) == 0x02FF
    o, elements, texts, comments = 10, [], [], []
    while True:
        if o >= len(b):
            raise DecodeError("PICT opcode stream ends without OpEndPic")
        if v2:
            o += o & 1
            op, o = u16(b, o), o + 2
        else:
            op, o = b[o], o + 1
        start = o
        entry: dict[str, Any] = {"index": len(elements) + 1, "offset": start - (2 if v2 else 1),
                                 "opcode": f"0x{op:04X}" if v2 else f"0x{op:02X}", "name": PICT_NAMES.get(op, "")}
        if op == 0xFF:
            entry["length"] = 0
            elements.append(entry)
            break
        if op == 0x11:
            o += 2 if v2 else 1
        elif op == 0x0C00:
            o += 24
        elif op == 0x01 or 0x70 <= op <= 0x74 or 0x80 <= op <= 0x84:
            o += u16(b, o)
        elif op in (0x28, 0x29, 0x2A, 0x2B):
            o += {0x28: 4, 0x29: 1, 0x2A: 1, 0x2B: 2}[op]
            text = b[o + 1:o + 1 + b[o]].decode("mac_roman")
            entry["text"] = text
            texts.append(text)
            o += 1 + b[o]
        elif op in (0x2C, 0x2D, 0x2E):
            if op == 0x2C:
                entry["font_id"] = u16(b, o + 2)
                entry["font_name"] = b[o + 5:o + 5 + b[o + 4]].decode("mac_roman")
            o += 2 + u16(b, o)
        elif op == 0xA0:
            entry["kind"] = u16(b, o)
            comments.append(u16(b, o))
            o += 2
        elif op == 0xA1:
            entry["kind"] = u16(b, o)
            comments.append(u16(b, o))
            o += 4 + u16(b, o + 2)
        elif op in (0x90, 0x91, 0x98, 0x99):
            o, info = _pict_pixels(b, o, v2, op in (0x98, 0x99), op in (0x91, 0x99))
            entry.update(info)
        elif op in PICT_FIXED:
            o += PICT_FIXED[op]
        else:
            raise DecodeError(f"PICT opcode 0x{op:X} at 0x{entry['offset']:X} is not decoded")
        entry["length"] = o - start
        elements.append(entry)
    d = base_decode("QuickDraw Picture", o)
    d["trailing_bytes"] = len(b) - o
    d["properties"] = {"declared_size_word": u16(b, 0), "actual_size_bytes": len(b),
                       "bounds": rect(b, 2), "quickdraw_version": "version_2" if v2 else "version_1",
                       "opcode_stream_offset": 10, "opcode_decode_status": "verified",
                       "opcode_count": len(elements), "comment_kinds": comments, "text": texts,
                       "render_exports": []}
    d["elements"] = elements
    return d


def _unpack_bits(b: bytes, o: int, row_bytes: int) -> tuple[bytes, int]:
    """One PackBits row: a flag byte n, n + 1 literal bytes (n < 128) or 257 - n copies of the next
    byte (n > 128; 128 is skipped)."""
    out = bytearray()
    while len(out) < row_bytes:
        n = b[o]
        o += 1
        if n < 128:
            out += b[o:o + n + 1]
            o += n + 1
        elif n > 128:
            out += bytes([b[o]]) * (257 - n)
            o += 1
    return bytes(out[:row_bytes]), o


def decode_snd(b: bytes) -> dict[str, Any]:
    if len(b) < 42:
        raise DecodeError("snd resource shorter than sampled-sound header")
    fmt = u16(b, 0)
    if fmt != 1:
        raise DecodeError(f"unsupported snd format {fmt}")
    modifier_count = u16(b, 2)
    command_count_offset = 4 + modifier_count * 6
    command_count = u16(b, command_count_offset)
    commands = []
    off = command_count_offset + 2
    sound_header_offset = None
    for i in range(command_count):
        cmd = u16(b, off)
        param1 = u16(b, off + 2)
        param2 = u32(b, off + 4)
        commands.append({"index": i + 1, "command": f"0x{cmd:04X}",
                         "data_offset_flag": bool(cmd & 0x8000),
                         "command_code": cmd & 0x7FFF, "param1": param1, "param2": param2})
        if (cmd & 0x7FFF) in (80, 81):
            sound_header_offset = param2
        off += 8
    if sound_header_offset is None or sound_header_offset + 22 > len(b):
        raise DecodeError("snd has no valid buffer/sound command header")
    o = sound_header_offset
    sample_length = u32(b, o + 4)
    sample_rate_fixed = u32(b, o + 8)
    encoding = b[o + 20]
    data_offset = o + 22
    if encoding != 0:
        raise DecodeError(f"unsupported compressed snd encoding {encoding}")
    if data_offset + sample_length > len(b):
        raise DecodeError("snd sample bytes are truncated")
    d = base_decode("Classic Macintosh snd Format 1 Sampled Sound", data_offset + sample_length)
    d["trailing_bytes"] = len(b) - d["consumed_bytes"]
    d["properties"] = {
        "format_number": fmt, "modifier_count": modifier_count,
        "modifier_synth_id": u16(b, 4) if modifier_count else None,
        "modifier_init_options": f"0x{u32(b, 6):08X}" if modifier_count else None,
        "command_count": command_count, "sound_header_offset": o,
        "sample_pointer": u32(b, o), "sample_length": sample_length,
        "sample_rate_fixed_16_16": f"0x{sample_rate_fixed:08X}",
        "sample_rate_hz": sample_rate_fixed / 65536.0,
        "loop_start": u32(b, o + 12), "loop_end": u32(b, o + 16),
        "encoding": encoding, "compression": "none", "channels": 1,
        "sample_width_bits": 8, "base_frequency_midi": b[o + 21],
        "sample_data_offset": data_offset,
        "sample_sha256": hashlib.sha256(b[data_offset:data_offset + sample_length]).hexdigest(),
    }
    d["elements"] = commands
    return d


def decode_code(b: bytes, rid: int) -> dict[str, Any]:
    d = base_decode("Motorola 68000 CODE Segment", len(b))
    d["properties"] = {"segment_size_bytes": len(b), "first_u16_be": u16(b, 0),
                       "second_u16_be": u16(b, 2), "architecture": "Motorola 68000",
                       "decompilation_status": "see sibling .c and .decomp.c files"}
    if rid == 0:
        if len(b) < 16:
            raise DecodeError("CODE 0 header truncated")
        jump_table_size = u32(b, 8)
        if jump_table_size % 8 or 16 + jump_table_size > len(b):
            raise DecodeError("CODE 0 jump-table size is inconsistent")
        entries = []
        for i in range(jump_table_size // 8):
            o = 16 + i * 8
            if u16(b, o + 2) != 0x3F3C or u16(b, o + 6) != 0xA9F0:
                raise DecodeError(f"CODE 0 jump-table entry {i} lacks MOVE.W/LoadSeg stub")
            entries.append({"kind": "loadseg_jump_table_entry", "index": i,
                            "a5_offset": u32(b, 12) + i * 8,
                            "record_file_offset": o, "stored_tail": u16(b, o),
                            "target_file_offset": u16(b, o) + 4,
                            "segment_id": u16(b, o + 4),
                            "loader_stub_hex": b[o + 2:o + 8].hex()})
        d["properties"].update({"above_a5_size": u32(b, 0), "below_a5_size": u32(b, 4),
                                "jump_table_size_bytes": jump_table_size,
                                "jump_table_a5_offset": u32(b, 12),
                                "jump_table_entry_count": len(entries)})
        d["elements"] = entries
    return d


def decode_unknown(b: bytes, typ: str) -> dict[str, Any]:
    words = [u16(b, i) for i in range(0, len(b) - 1, 2)]
    printable = []
    for m in re.finditer(rb"[\x20-\x7e]{4,}", b):
        printable.append({"offset": m.start(), "text": m.group().decode("ascii")})
    d = base_decode(f"Undecoded {typ} Binary Structure", len(b))
    d["properties"] = {"word_aligned": len(b) % 2 == 0, "u16_word_count": len(words),
                       "zero_byte_count": b.count(0), "zero_byte_fraction": round(b.count(0) / len(b), 6) if b else 0,
                       "printable_ascii_runs": printable, "structure_status": "unresolved"}
    return d


DECODERS: dict[str, Callable[[bytes], dict[str, Any]]] = {
    "ALRT": decode_alrt, "BNDL": decode_bndl, "CNTL": decode_cntl,
    "DITL": decode_ditl, "DLOG": decode_dlog,
    "FREF": decode_fref, "PICT": decode_pict,
    "SIZE": decode_size, "STR#": decode_strlist, "TEXT": decode_text,
    "clut": decode_clut, "snds": decode_snd, "styl": decode_styl, "vers": decode_vers,
}


def extract_appledouble_resource_fork(path: Path) -> tuple[bytes, int]:
    data = path.read_bytes()
    if len(data) < 26 or u32(data, 0) != 0x00051607:
        raise DecodeError(f"{path} is not AppleDouble")
    count = u16(data, 24)
    for i in range(count):
        o = 26 + 12 * i
        entry_id, entry_off, entry_len = u32(data, o), u32(data, o + 4), u32(data, o + 8)
        if entry_id == 2:
            if entry_off + entry_len > len(data):
                raise DecodeError("AppleDouble resource-fork entry is truncated")
            return data[entry_off:entry_off + entry_len], entry_off
    raise DecodeError("AppleDouble has no resource-fork entry")


def parse_fork(fork: bytes) -> list[dict[str, Any]]:
    if len(fork) < 16:
        raise DecodeError("resource fork header truncated")
    data_off, map_off, data_len, map_len = (u32(fork, n) for n in (0, 4, 8, 12))
    if data_off + data_len > len(fork) or map_off + map_len > len(fork):
        raise DecodeError("resource fork sections exceed file")
    type_base = map_off + u16(fork, map_off + 24)
    name_base = map_off + u16(fork, map_off + 26)
    type_count = u16(fork, type_base) + 1
    out = []
    for ti in range(type_count):
        te = type_base + 2 + 8 * ti
        typ = fork[te:te + 4].decode("mac_roman")
        ref_count = u16(fork, te + 4) + 1
        ref_base = type_base + u16(fork, te + 6)
        for ri in range(ref_count):
            re_off = ref_base + 12 * ri
            rid, name_off = i16(fork, re_off), u16(fork, re_off + 2)
            attrs_offset = u32(fork, re_off + 4)
            attrs, rel = attrs_offset >> 24, attrs_offset & 0xFFFFFF
            size_off = data_off + rel
            size = u32(fork, size_off)
            payload_off = size_off + 4
            if payload_off + size > len(fork):
                raise DecodeError(f"{typ}:{rid} payload truncated")
            name = None
            name_hex = None
            if name_off != 0xFFFF:
                name, _, name_hex = pstring(fork, name_base + name_off)
            out.append({"type": typ, "id": rid, "name": name, "name_bytes_hex": name_hex,
                        "attributes": attrs, "payload_offset": payload_off,
                        "size": size, "payload": fork[payload_off:payload_off + size]})
    return out


def decode_word_stream(b: bytes, fmt: str) -> dict[str, Any]:
    if len(b) % 2:
        raise DecodeError(f"{fmt} is not word-aligned")
    values = [u16(b, o) for o in range(0, len(b), 2)]
    d = base_decode(fmt, len(b))
    d["properties"] = {"word_count": len(values), "word_width_bytes": 2,
                       "byte_order": "big_endian", "field_semantics": "partially_unresolved"}
    d["elements"] = [{"index": i + 1, "offset": i * 2, "u16_be": value}
                     for i, value in enumerate(values)]
    return d
