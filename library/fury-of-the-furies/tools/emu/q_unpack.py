#!/usr/bin/env python3
"""Run the game's own decompressor (CODE 2:0x3ec4, `q_unpack`) on compressed data resources.

    nix-shell --run 'python3 tools/emu/q_unpack.py mac-1.1 QMAP'          # every QMAP
    nix-shell --run 'python3 tools/emu/q_unpack.py mac-1.1 QMAP 0 1 2'    # some ids
    nix-shell --run 'python3 tools/emu/q_unpack.py mac-1.1 --all'         # every type its callers load

Output: sources/extracted/<edition>/unpacked/<TYPE>/<ID>.bin and unpacked/index.json (sizes,
SHA-256 of input and output, the header fields). These are the original routine's results, the
reference for the port in tools/formats/q_unpack.py.

How the game calls it (CONFIRMED, CODE 10:0x142 for QMAP): set_data_resource_buffer(buffer);
load_data_resource('QMAP', id) reads the compressed bytes into buffer; then the source pointer
A5-0x6ed2 and the destination pointer A5-0x6ed6 are set (2:0x3eb6, 2:0x3ea8) and 2:0x3ec4 runs;
2:0x3e8c clears them. Its other inputs: A5-0x6ece, the 30,000-byte code buffer CODE 3:0x4
allocates (the routine writes its decoder there), and static tables of the A5 world. The output
length is the first 20 bits of the stream (read by the routine at 2:0x3f0e).

Traps the routine executes, emulated: _CompactMem (returns 4 MB), _MoveHHi, _HLock, _HUnlock,
$A0BD (unnamed in Traps.a 3.29; called after the decoder is generated: a no-op here, the
emulator has no instruction cache), _NewHandle (only reached with no destination: not here),
_Debugger (stops the run).
"""

from __future__ import annotations

import hashlib
import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from mac68k import ROOT, Mac68k, reg_d0, set_a0, set_d0  # noqa: E402

SEG, ENTRY = 2, 0x3ec4
SRC, DEST, DEST_HANDLE, CODEBUF = -0x6ed2, -0x6ed6, -0x6eda, -0x6ece
# Callers of 2:0x3ec4 load these types (tools/decomp/type_loads.py, functions.json callers).
Q_TYPES = ("QMAP", "QBRT", "QB16", "QBRX", "QFLM", "QMOD")


def bits(b: bytes, offset: int, width: int) -> int:
    v = int.from_bytes(b[offset // 8: offset // 8 + 8].ljust(8, b"\0"), "big")
    return (v >> (64 - offset % 8 - width)) & ((1 << width) - 1)


def header(b: bytes) -> dict:
    """The five fields 2:0x3f02..0x3f50 read: widths 20, 3, 9, 12, 3 bits from bit 0."""
    out, at = {}, 0
    for name, w in (("unpacked_size", 20), ("field_3bit_a", 3), ("field_9bit", 9), ("field_12bit", 12), ("field_3bit_b", 3)):
        out[name] = bits(b, at, w)
        at += w
    return out


class QUnpacker:
    def __init__(self, edition: str):
        self.mac = Mac68k(edition)
        m = self.mac
        m.write_u32(m.a5(CODEBUF), m.new_ptr(30000))
        self.src = m.new_ptr(0x80000)
        self.dest = m.new_ptr(0x200000)

        def debugger(uc):
            raise RuntimeError("_Debugger reached")

        def new_handle(uc):
            h = m.new_handle(reg_d0(uc))
            set_a0(uc, h)
            set_d0(uc, 0)

        nothing = lambda uc: set_d0(uc, 0)  # noqa: E731
        m.trap_sites(SEG, {0x3ed2: lambda uc: set_d0(uc, 0x400000),   # _CompactMem
                           0x3eea: nothing, 0x3ef0: nothing,           # _MoveHHi, _HLock
                           0x3f9c: nothing, 0x3fb2: new_handle, 0x3fbc: debugger,
                           0x3fc2: nothing, 0x3fe4: debugger,
                           0x426a: nothing,                            # $A0BD
                           0x4406: nothing, 0x4412: nothing})          # _HUnlock

    def unpack(self, packed: bytes) -> bytes:
        m = self.mac
        size = header(packed)["unpacked_size"]
        m.uc.mem_write(self.src, packed + bytes(16))
        m.uc.mem_write(self.dest, bytes(size + 16))
        m.write_u32(m.a5(SRC), self.src)
        m.write_u32(m.a5(DEST), self.dest)
        m.write_u32(m.a5(DEST_HANDLE), 0)
        m.call(SEG, ENTRY, [(0, 4)])
        for g in (SRC, DEST, DEST_HANDLE):       # 2:0x3e8c, as the callers do
            m.write_u32(m.a5(g), 0)
        return bytes(m.uc.mem_read(self.dest, size))


def main() -> int:
    if len(sys.argv) < 3:
        print(__doc__)
        return 2
    edition = sys.argv[1]
    ex = ROOT / "sources" / "extracted" / edition
    records = json.loads((ex / "datafork_resources.json").read_text())
    if sys.argv[2] == "--all":
        todo = [r for r in records if r["type"] in Q_TYPES]
    else:
        ids = {int(x) for x in sys.argv[3:]}
        todo = [r for r in records if r["type"] == sys.argv[2] and (not ids or r["id"] in ids)]
    out = ex / "unpacked"
    index_path = out / "index.json"
    index = json.loads(index_path.read_text()) if index_path.exists() else {}
    q = QUnpacker(edition)
    failed = 0
    for r in todo:
        packed = (ex / r["payload"]).read_bytes()
        key = f"{r['type']}/{r['id']}"
        try:
            data = q.unpack(packed)
        except (RuntimeError, MemoryError) as e:
            failed += 1
            index[key] = {"error": str(e)}
            print(f"{key}: FAILED {e}")
            continue
        d = out / r["type"].replace(" ", "_")
        d.mkdir(parents=True, exist_ok=True)
        (d / f"{r['id']}.bin").write_bytes(data)
        index[key] = {"packed_size": len(packed), "packed_sha256": hashlib.sha256(packed).hexdigest(),
                      "unpacked_size": len(data), "unpacked_sha256": hashlib.sha256(data).hexdigest(),
                      "header": header(packed)}
    out.mkdir(parents=True, exist_ok=True)
    index_path.write_text(json.dumps(dict(sorted(index.items())), indent=1) + "\n")
    print(f"{len(todo) - failed}/{len(todo)} unpacked by the original routine into {out.relative_to(ROOT)}")
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
