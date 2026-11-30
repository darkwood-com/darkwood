#!/usr/bin/env python3
"""The application's globals below A5, as CODE 1:0x48 (the MPW runtime start-up) builds them.

CONFIRMED by its disassembly: DATA 0's words are copied upwards from A5 - (CODE 0's below-A5
size); after each zero word, as many zero bytes as the next word of ZERO 0 says; the copy ends at
A5. Then every DREL 0 word w makes the long at A5 + w an address by adding A5: relocation needs
an A5 value, so `below_a5()` leaves those longs unrelocated and returns their offsets.

    world, relocations = below_a5(edition)      # world[0] is A5 - len(world)
    table = slice_a5(world, -0x6e9e, 88)        # 88 bytes at A5 - 0x6e9e
"""

from __future__ import annotations

import struct
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]


def below_a5(edition: str) -> tuple[bytes, list[int]]:
    ex = ROOT / "sources" / "extracted" / edition
    code0 = (ex / "CODE" / "0.bin").read_bytes()
    below = struct.unpack_from(">I", code0, 4)[0]
    data = (ex / "DATA" / "0.bin").read_bytes()
    zero = (ex / "ZERO" / "0.bin").read_bytes()
    world, z = bytearray(), 0
    for i in range(0, len(data), 2):
        w = data[i:i + 2]
        world += w
        if w == b"\0\0":
            world += bytes(struct.unpack_from(">H", zero, z)[0])
            z += 2
    if len(world) != below:
        raise ValueError(f"DATA 0 + ZERO 0 expand to {len(world)} bytes, CODE 0 says {below}")
    drel = (ex / "DREL" / "0.bin").read_bytes()
    relocations = [struct.unpack_from(">h", drel, i)[0] for i in range(0, len(drel), 2)]
    return bytes(world), relocations


def slice_a5(world: bytes, offset: int, length: int) -> bytes:
    """`length` bytes at A5 + offset (offset < 0)."""
    start = len(world) + offset
    if start < 0 or start + length > len(world):
        raise IndexError(f"A5{offset:+#x} + {length} is outside the {len(world)}-byte world")
    return world[start:start + length]
