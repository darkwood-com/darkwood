#!/usr/bin/env python3
"""A 68020 instruction decoder for the subset the game's compiled routines use.

Written here rather than taken from Capstone, whose PC-relative targets and index scales were
found wrong for this code (docs/reverse-engineering/PIPELINE.md). Anything outside the subset
raises Unsupported, so the generator refuses a routine instead of guessing.

Addresses are emulator addresses: CODE n is loaded at 0x100000 + n * 0x10000, and offsets are
offsets in the CODE resource (its 4-byte header included), as everywhere in this project.
"""

from __future__ import annotations

import struct
from dataclasses import dataclass, field

SIZES = {1: "b", 2: "w", 4: "l"}
CONDITIONS = ["t", "f", "hi", "ls", "cc", "cs", "ne", "eq", "vc", "vs", "pl", "mi", "ge", "lt", "gt", "le"]


class Unsupported(Exception):
    pass


@dataclass
class EA:
    """mode: dn an ind postinc predec disp index absw absl pcdisp pcindex imm."""
    mode: str
    reg: int = 0
    disp: int = 0
    imm: int = 0
    xreg: str = ""          # index register "d3" / "a1"
    xlong: bool = False
    scale: int = 1
    addr: int = 0           # absolute / PC-relative address, resolved
    indirect: str = ""      # full-format memory indirection: "pre" / "post" indexed
    od: int = 0             # its outer displacement
    nobase: bool = False    # full format with the base register suppressed (base 0)

    def __str__(self) -> str:
        m = self.mode
        if m == "dn": return f"d{self.reg}"
        if m == "an": return f"a{self.reg}"
        if m == "ind": return f"(a{self.reg})"
        if m == "postinc": return f"(a{self.reg})+"
        if m == "predec": return f"-(a{self.reg})"
        if m == "disp": return f"{self.disp}(a{self.reg})"
        if m == "index" and self.nobase and not self.indirect:
            return f"({self.disp},{self.xreg}.{'l' if self.xlong else 'w'}*{self.scale})"
        if m == "index" and self.indirect:
            x = f"{self.xreg}.{'l' if self.xlong else 'w'}*{self.scale}" if self.xreg else ""
            inner = f"{self.disp},a{self.reg}" + (f",{x}" if x and self.indirect == "pre" else "")
            return f"([{inner}]" + (f",{x}" if x and self.indirect == "post" else "") + f",{self.od})"
        if m == "index": return f"{self.disp}(a{self.reg},{self.xreg}.{'l' if self.xlong else 'w'}*{self.scale})"
        if m in ("absw", "absl", "pcdisp"): return f"${self.addr:x}"
        if m == "pcindex": return f"${self.addr:x}(pc,{self.xreg}.{'l' if self.xlong else 'w'}*{self.scale})"
        if m == "imm": return f"#{self.imm:#x}"
        return m


@dataclass
class Insn:
    addr: int
    length: int
    op: str                       # mnemonic without size
    size: int = 0                 # 1 / 2 / 4, 0 when none
    src: EA | None = None
    dst: EA | None = None
    cond: str = ""                # Bcc / DBcc / Scc
    target: int = 0               # branch target
    extra: dict = field(default_factory=dict)

    @property
    def next(self) -> int:
        return self.addr + self.length

    def __str__(self) -> str:
        s = self.op + (self.cond if self.cond else "") + (f".{SIZES[self.size]}" if self.size else "")
        ops = [str(o) for o in (self.src, self.dst) if o is not None]
        if self.target:
            ops.append(f"${self.target:x}")
        if self.extra:
            ops.append(str(self.extra))
        return f"{self.addr:#x}: {s} {', '.join(ops)}"


class Decoder:
    def __init__(self, mem: bytes):
        self.mem = mem

    def u16(self, a: int) -> int:
        return struct.unpack_from(">H", self.mem, a)[0]

    def s16(self, a: int) -> int:
        return struct.unpack_from(">h", self.mem, a)[0]

    def s32(self, a: int) -> int:
        return struct.unpack_from(">i", self.mem, a)[0]

    # effective addresses ----------------------------------------------------------------
    def ea(self, mode: int, reg: int, size: int, p: int) -> tuple[EA, int]:
        """Decode the EA whose extension words start at p; returns it and the new p."""
        if mode == 0: return EA("dn", reg), p
        if mode == 1: return EA("an", reg), p
        if mode == 2: return EA("ind", reg), p
        if mode == 3: return EA("postinc", reg), p
        if mode == 4: return EA("predec", reg), p
        if mode == 5: return EA("disp", reg, disp=self.s16(p)), p + 2
        if mode == 6:
            e, p2 = self._index(p, p)
            e.mode, e.reg = "index", reg
            return e, p2
        if reg == 0: return EA("absw", addr=self.s16(p) & 0xFFFFFFFF), p + 2
        if reg == 1: return EA("absl", addr=self.s32(p) & 0xFFFFFFFF), p + 4
        if reg == 2: return EA("pcdisp", addr=(p + self.s16(p)) & 0xFFFFFFFF), p + 2
        if reg == 3:
            e, p2 = self._index(p, p)
            e.mode = "pcindex"
            e.addr = ((0 if e.nobase else p) + e.disp) & 0xFFFFFFFF
            return e, p2
        if reg == 4:
            if size == 1: return EA("imm", imm=self.u16(p) & 0xFF), p + 2
            if size == 2: return EA("imm", imm=self.u16(p)), p + 2
            if size == 4: return EA("imm", imm=self.s32(p) & 0xFFFFFFFF), p + 4
        raise Unsupported(f"EA mode 7/{reg}")

    def _index(self, p: int, base: int) -> tuple[EA, int]:
        ext = self.u16(p)
        e = EA("index", xreg=("a" if ext & 0x8000 else "d") + str((ext >> 12) & 7),
               xlong=bool(ext & 0x0800), scale=1 << ((ext >> 9) & 3))
        if not ext & 0x0100:                                  # brief format: d8
            d = ext & 0xFF
            e.disp = d - 0x100 if d & 0x80 else d
            return e, p + 2
        # full format (68020): base displacement, no memory indirection (refused otherwise)
        if ext & 0x0080:
            e.nobase = True                                   # (bd, Xn): no base register
        iis = ext & 0x0007
        if iis == 4 or (ext & 0x0040 and iis > 4):
            raise Unsupported(f"{p:#x}: reserved index / indirect combination")
        if ext & 0x0040:
            e.xreg = ""                                       # index suppressed
        bd = (ext >> 4) & 3
        p += 2
        if bd == 2:
            e.disp, p = self.s16(p), p + 2
        elif bd == 3:
            e.disp, p = self.s32(p), p + 4
        elif bd == 1:
            e.disp = 0
        else:
            raise Unsupported(f"{p:#x}: reserved base displacement size")
        if iis:                                               # ([bd,An,Xn],od) / ([bd,An],Xn,od)
            e.indirect = "pre" if iis < 4 else "post"
            od = iis & 3
            if od == 2:
                e.od, p = self.s16(p), p + 2
            elif od == 3:
                e.od, p = self.s32(p), p + 4
        return e, p

    # instructions ------------------------------------------------------------------------
    def decode(self, a: int) -> Insn:
        w = self.u16(a)
        p = a + 2
        hi = w >> 12
        I = lambda op, **k: Insn(a, 0, op, **k)  # noqa: E731

        def done(i: Insn, end: int) -> Insn:
            i.length = end - a
            return i

        mode, reg = (w >> 3) & 7, w & 7
        sz2 = {0: 1, 1: 2, 2: 4}.get((w >> 6) & 3)          # the usual size field

        if w == 0x4E75: return done(I("rts"), p)
        if w == 0x4E74:                                     # rtd #d: return, then the arguments popped
            return done(I("rts", src=EA("imm", imm=self.s16(p) & 0xFFFFFFFF)), p + 2)
        if w == 0x4E71: return done(I("nop"), p)
        if w & 0xFFF8 == 0x4E50:
            return done(I("link", dst=EA("an", reg), src=EA("imm", imm=self.s16(p) & 0xFFFFFFFF)), p + 2)
        if w & 0xFFF8 == 0x4E58: return done(I("unlk", dst=EA("an", reg)), p)
        if w & 0xF000 == 0xA000: return done(I("trap_a", extra={"word": w}), p)

        if hi in (1, 2, 3):                                   # move / movea
            size = {1: 1, 3: 2, 2: 4}[hi]
            s, p = self.ea(mode, reg, size, p)
            dmode, dreg = (w >> 6) & 7, (w >> 9) & 7
            d, p = self.ea(dmode, dreg, size, p)
            return done(I("movea" if dmode == 1 else "move", size=size, src=s, dst=d), p)

        if hi == 7 and not w & 0x100:
            v = w & 0xFF
            return done(I("moveq", size=4, src=EA("imm", imm=(v - 0x100 if v & 0x80 else v) & 0xFFFFFFFF),
                          dst=EA("dn", (w >> 9) & 7)), p)

        if hi == 6:                                           # Bcc / BRA / BSR
            c = (w >> 8) & 0xF
            d = w & 0xFF
            if d == 0: disp, end = self.s16(p), p + 2
            elif d == 0xFF: disp, end = self.s32(p), p + 4
            else: disp, end = (d - 0x100 if d & 0x80 else d), p
            t = (p + disp) & 0xFFFFFFFF
            if c == 0: return done(I("bra", target=t), end)
            if c == 1: return done(I("bsr", target=t), end)
            return done(I("bcc", cond=CONDITIONS[c], target=t), end)

        if hi == 5:
            if (w >> 6) & 3 == 3:
                c = CONDITIONS[(w >> 8) & 0xF]
                if mode == 1:
                    return done(I("dbcc", cond=c, dst=EA("dn", reg), target=(p + self.s16(p)) & 0xFFFFFFFF), p + 2)
                d, p = self.ea(mode, reg, 1, p)
                return done(I("scc", cond=c, size=1, dst=d), p)
            q = (w >> 9) & 7 or 8
            d, p = self.ea(mode, reg, sz2, p)
            return done(I("subq" if w & 0x100 else "addq", size=sz2, src=EA("imm", imm=q), dst=d), p)

        if w & 0xFF00 in (0x0000, 0x0200, 0x0400, 0x0600, 0x0A00, 0x0C00) and (w >> 6) & 3 != 3:
            op = {0x00: "ori", 0x02: "andi", 0x04: "subi", 0x06: "addi", 0x0A: "eori", 0x0C: "cmpi"}[w >> 8]
            if mode == 7 and reg == 4:
                raise Unsupported(f"{op} to CCR/SR")
            s, p = self.ea(7, 4, sz2, p)
            d, p = self.ea(mode, reg, sz2, p)
            return done(I(op, size=sz2, src=s, dst=d), p)

        if w & 0xF9C0 == 0x00C0 and w & 0x0600 != 0x0600:      # cmp2 / chk2
            ext = self.u16(p)
            size = {0: 1, 1: 2, 2: 4}[(w >> 9) & 3]
            s, p2 = self.ea(mode, reg, size, p + 2)
            r = ("a" if ext & 0x8000 else "d") + str((ext >> 12) & 7)
            return done(I("chk2" if ext & 0x800 else "cmp2", size=size, src=s, extra={"reg": r}), p2)

        if w & 0xF100 == 0x0100 or w & 0xFF00 == 0x0800:       # btst / bchg / bclr / bset
            kind = ["btst", "bchg", "bclr", "bset"][(w >> 6) & 3]
            if w & 0x100:
                s = EA("dn", (w >> 9) & 7)
            else:
                s = EA("imm", imm=self.u16(p) & 0xFF)
                p += 2
            d, p = self.ea(mode, reg, 1, p)
            return done(I(kind, size=4 if d.mode == "dn" else 1, src=s, dst=d), p)

        if w & 0xF8C0 == 0xE8C0:                                # bit fields
            kind = ["bftst", "bfextu", "bfchg", "bfexts", "bfclr", "bfffo", "bfset", "bfins"][(w >> 8) & 7]
            ext = self.u16(p)
            d, p = self.ea(mode, reg, 1, p + 2)
            off = ("d", (ext >> 6) & 7) if ext & 0x800 else ("i", (ext >> 6) & 31)
            wid = ("d", ext & 7) if ext & 0x20 else ("i", (ext & 31) or 32)
            return done(I(kind, dst=d, extra={"reg": (ext >> 12) & 7, "offset": off, "width": wid}), p)

        if hi == 4:
            if w & 0xF1C0 == 0x41C0 and mode > 1:
                s, p = self.ea(mode, reg, 4, p)
                return done(I("lea", size=4, src=s, dst=EA("an", (w >> 9) & 7)), p)
            if w & 0xFFC0 == 0x4840 and mode != 0:
                s, p = self.ea(mode, reg, 4, p)
                return done(I("pea", size=4, src=s), p)
            if w & 0xFFF8 == 0x4840: return done(I("swap", size=4, dst=EA("dn", reg)), p)
            if w & 0xFFF8 == 0x4880: return done(I("ext", size=2, dst=EA("dn", reg)), p)
            if w & 0xFFF8 == 0x48C0: return done(I("ext", size=4, dst=EA("dn", reg)), p)
            if w & 0xFFF8 == 0x49C0: return done(I("extb", size=4, dst=EA("dn", reg)), p)
            if w & 0xFB80 == 0x4880:                            # movem
                mask = self.u16(p)
                size = 4 if w & 0x40 else 2
                e, p = self.ea(mode, reg, size, p + 2)
                to_regs = bool(w & 0x400)
                regs = []
                for b in range(16):
                    if mask >> b & 1:
                        n = (15 - b) if (mode == 4 and not to_regs) else b
                        regs.append(("d" if n < 8 else "a") + str(n & 7))
                regs.sort(key=lambda r: (r[0] == "a", int(r[1])))
                return done(I("movem", size=size, dst=e, extra={"regs": regs, "to_regs": to_regs}), p)
            if w & 0xFFC0 == 0x4E80 or w & 0xFFC0 == 0x4EC0:
                s, p = self.ea(mode, reg, 4, p)
                return done(I("jsr" if w & 0x40 == 0 else "jmp", src=s), p)
            if w & 0xFF00 in (0x4200, 0x4400, 0x4600, 0x4A00) and (w >> 6) & 3 != 3:
                op = {0x42: "clr", 0x44: "neg", 0x46: "not", 0x4A: "tst"}[w >> 8]
                d, p = self.ea(mode, reg, sz2, p)
                return done(I(op, size=sz2, dst=d), p)
            if w & 0xFFC0 in (0x4C00, 0x4C40):                  # mul.l / div.l
                ext = self.u16(p)
                s, p = self.ea(mode, reg, 4, p + 2)
                kind = ("div" if w & 0x40 else "mul") + ("s" if ext & 0x800 else "u")
                return done(I(kind + "_l", size=4, src=s,
                              extra={"dl": (ext >> 12) & 7, "dh": ext & 7, "wide": bool(ext & 0x400)}), p)
            raise Unsupported(f"{a:#x}: 4xxx word {w:04x}")

        if hi in (8, 9, 0xB, 0xC, 0xD):
            dreg = (w >> 9) & 7
            opm = (w >> 6) & 7
            if hi in (8, 0xC) and opm in (3, 7):                # div.w / mul.w
                s, p = self.ea(mode, reg, 2, p)
                kind = ("div" if hi == 8 else "mul") + ("s" if opm == 7 else "u")
                return done(I(kind + "_w", size=2, src=s, dst=EA("dn", dreg)), p)
            if hi in (9, 0xB, 0xD) and opm in (3, 7):            # suba / cmpa / adda
                size = 4 if opm == 7 else 2
                s, p = self.ea(mode, reg, size, p)
                return done(I({9: "suba", 0xB: "cmpa", 0xD: "adda"}[hi], size=size, src=s, dst=EA("an", dreg)), p)
            if hi == 0xC and w & 0x130 == 0x100 and opm in (5, 6) and mode in (0, 1):
                if opm == 5 and mode == 0: return done(I("exg", src=EA("dn", dreg), dst=EA("dn", reg)), p)
                if opm == 5 and mode == 1: return done(I("exg", src=EA("an", dreg), dst=EA("an", reg)), p)
                if opm == 6 and mode == 1: return done(I("exg", src=EA("dn", dreg), dst=EA("an", reg)), p)
            size = {0: 1, 1: 2, 2: 4, 4: 1, 5: 2, 6: 4}[opm]
            if hi in (9, 0xD) and opm >= 4 and mode in (0, 1):    # addx / subx Dy,Dx or -(Ay),-(Ax)
                k = "dn" if mode == 0 else "predec"
                return done(I("subx" if hi == 9 else "addx", size=size, src=EA(k, reg), dst=EA(k, dreg)), p)
            if hi in (8, 0xC) and opm == 4 and mode in (0, 1):
                raise Unsupported(f"{a:#x}: sbcd / abcd")
            if hi == 0xB:
                if opm < 4:
                    s, p = self.ea(mode, reg, size, p)
                    return done(I("cmp", size=size, src=s, dst=EA("dn", dreg)), p)
                if mode == 1:
                    raise Unsupported(f"{a:#x}: cmpm")
                d, p = self.ea(mode, reg, size, p)
                return done(I("eor", size=size, src=EA("dn", dreg), dst=d), p)
            op = {8: "or", 9: "sub", 0xC: "and", 0xD: "add"}[hi]
            e, p = self.ea(mode, reg, size, p)
            if opm < 4:
                return done(I(op, size=size, src=e, dst=EA("dn", dreg)), p)
            return done(I(op, size=size, src=EA("dn", dreg), dst=e), p)

        if hi == 0xE:
            if (w >> 6) & 3 == 3:
                raise Unsupported(f"{a:#x}: memory shift")
            size = sz2
            kind = ["as", "ls", "rox", "ro"][(w >> 3) & 3] + ("l" if w & 0x100 else "r")
            cnt = EA("dn", (w >> 9) & 7) if w & 0x20 else EA("imm", imm=((w >> 9) & 7) or 8)
            return done(I(kind, size=size, src=cnt, dst=EA("dn", reg)), p)

        raise Unsupported(f"{a:#x}: word {w:04x}")
